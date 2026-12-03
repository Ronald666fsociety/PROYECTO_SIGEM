<?php

namespace Tests\Feature;

use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\Prediccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class PredictiveProtocolTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_validated_counts_are_exported_to_the_aggregate_engine(): void
    {
        $district = User::factory()->distrito()->create();
        ConteoMembresia::factory()->create([
            'anio' => 2025, 'mes' => 1, 'total_activos' => 70, 'estado' => 'validado',
        ]);
        ConteoMembresia::factory()->create([
            'anio' => 2025, 'mes' => 1, 'total_activos' => 999, 'estado' => 'cerrado',
        ]);
        $paths = [];
        Process::fake(function (PendingProcess $process) use (&$paths) {
            $paths = $this->paths($process);
            $input = json_decode(file_get_contents($paths['input']), true);
            $this->assertCount(1, $input['serie']);
            $this->assertSame(70, $input['serie'][0]['total_activos']);
            $this->assertSame(1, $input['serie'][0]['registros_iglesia_mes']);
            $this->assertCount(1, $input['serie'][0]['iglesias_incluidas']);
            file_put_contents($paths['output'], json_encode([
                'estado' => 'no_evaluable', 'error' => 'Historia insuficiente para evaluar.',
            ]));

            return Process::result(exitCode: 2);
        });

        $this->actingAs($district)->post(route('prediccion.ejecutar'), ['horizonte' => 1])
            ->assertRedirect(route('prediccion.index'))
            ->assertSessionHas('error', 'Compuerta de calidad: Historia insuficiente para evaluar.');

        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('--input-json', $process->command, true), 1);
        $this->assertDatabaseCount('predicciones', 0);
        $this->assertFileDoesNotExist($paths['input']);
        $this->assertFileDoesNotExist($paths['output']);
    }

    public function test_evaluation_keeps_snapshot_and_does_not_declare_platform_inviable_when_holt_loses(): void
    {
        $district = User::factory()->distrito()->create();
        $payload = $this->engineResult();
        Process::fake(function (PendingProcess $process) use ($payload) {
            $paths = $this->paths($process);
            file_put_contents($paths['output'], json_encode($payload));

            return Process::result();
        });

        $response = $this->actingAs($district)->post(route('prediccion.ejecutar'), ['horizonte' => 1]);

        $prediction = Prediccion::query()->sole();
        $response->assertRedirect(route('prediccion.resultado', $prediction));
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('--input-json', $process->command, true), 1);
        $this->assertSame('pendiente', $prediction->estado);
        $this->assertSame('ultimo_valor', $prediction->mejor_metodo);
        $this->assertSame('evaluacion_real', $prediction->modo_datos);
        $normalizeObjectKeys = static fn (array $series): array => array_map(static function (array $row): array {
            ksort($row);

            return $row;
        }, $series);
        $this->assertSame(
            $normalizeObjectKeys($payload['serie_historica']),
            $normalizeObjectKeys($prediction->resultados_validacion['serie_historica']),
        );
        $this->assertSame(str_repeat('a', 64), $prediction->resultados_validacion['trazabilidad']['version_serie_sha256']);
        $this->assertEquals($payload['pronosticos_por_metodo'], $prediction->resultados_validacion['pronosticos_por_metodo']);
        $this->assertDatabaseHas('prediccion_valores', [
            'prediccion_id' => $prediction->id, 'anio' => 2025, 'mes' => 2,
            'valor_predicho' => 105, 'intervalo_inferior' => null, 'intervalo_superior' => null,
        ]);

        ConteoMembresia::factory()->create([
            'anio' => 2026, 'mes' => 1, 'total_activos' => 900, 'estado' => 'validado',
        ]);

        $this->get(route('prediccion.resultado', $prediction))
            ->assertOk()
            ->assertViewHas('serieHistorica', fn ($series): bool => $series->count() === 1 && $series->first()->total_activos === 100)
            ->assertViewHas('datosGrafica', fn (array $grafica): bool => $grafica['metodos']['regresion_lineal']['modo'] === 'futuro'
                && (float) $grafica['metodos']['regresion_lineal']['puntos'][0]['valor'] === 106.0
                && $grafica['metodos']['holt']['puntos'][0]['valor'] === 105.0)
            ->assertSee('Error Absoluto Medio')
            ->assertSee('Raíz del Error Cuadrático Medio')
            ->assertDontSee('Holt no superó los métodos de referencia');
    }

    public function test_older_evaluation_charts_show_saved_holdout_when_future_values_are_missing(): void
    {
        $district = User::factory()->distrito()->create();
        $prediction = Prediccion::query()->create([
            'resultados_validacion' => [
                'registros_comprobacion_final' => [[
                    'metodo' => 'ultimo_valor', 'periodo_objetivo' => '2025-01', 'real' => 100, 'prediccion' => 96,
                ]],
            ],
        ]);

        $this->actingAs($district)->get(route('prediccion.resultado', $prediction))
            ->assertOk()
            ->assertViewHas('datosGrafica', fn (array $grafica): bool => $grafica['metodos'] === [
                'ultimo_valor' => [
                    'modo' => 'comprobacion',
                    'puntos' => [['periodo' => '2025-01', 'valor' => 96.0, 'real' => 100.0]],
                ],
            ]);
    }

    public function test_history_paginates_older_evaluations_and_keeps_the_latest_summary(): void
    {
        $district = User::factory()->distrito()->create();
        $this->freezeTime();
        $oldest = Prediccion::query()->create(['modo_datos' => 'prueba_funcional']);
        for ($index = 0; $index < 10; $index++) {
            $latest = Prediccion::query()->create(['modo_datos' => 'prueba_funcional']);
        }
        $oldestUrl = route('prediccion.resultado', $oldest);
        $secondPageUrl = route('prediccion.index', ['pagina_historial' => 2]).'#historial-evaluaciones';

        $firstPage = $this->actingAs($district)->get(route('prediccion.index'));
        $secondPage = $this->get($secondPageUrl);

        $firstPage->assertOk()->assertSee($secondPageUrl)->assertDontSee($oldestUrl);
        $secondPage->assertOk()
            ->assertSee($oldestUrl)
            ->assertViewHas('ultimaPrediccion', fn (Prediccion $prediction): bool => $prediction->is($latest));
    }

    public function test_synthetic_evaluation_remains_a_functional_test(): void
    {
        $district = User::factory()->distrito()->create();
        $payload = $this->engineResult();
        $payload['modo_datos'] = 'prueba_funcional';
        Process::fake(function (PendingProcess $process) use ($payload) {
            file_put_contents($this->paths($process)['output'], json_encode($payload));

            return Process::result();
        });

        $this->actingAs($district)->post(route('prediccion.ejecutar'), ['horizonte' => 1])
            ->assertRedirect();

        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('--input-json', $process->command, true), 1);
        $prediction = Prediccion::query()->sole();
        $this->assertFalse($prediction->es_viable);
        $this->get(route('prediccion.resultado', $prediction))
            ->assertOk()->assertSee('datos sintéticos')->assertDontSee('Históricos reales');
    }

    public function test_demo_csv_is_aggregated_and_renders_a_result_without_persisting_it(): void
    {
        $this->app->instance('env', 'local');
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->create(['codigo' => 'IG-001']);
        $secondChurch = Iglesia::factory()->create(['codigo' => 'IG-002']);
        $existingCount = ConteoMembresia::factory()->for($church, 'iglesia')->create([
            'anio' => 2025, 'mes' => 1, 'total_activos' => 707, 'estado' => 'validado',
        ]);
        $csv = "\xEF\xBB\xBFserie_prueba,codigo_iglesia,anio,mes,total_activos\n"
            ."sintetico,{$church->codigo},2025,1,63\n"
            ."sintetico,{$secondChurch->codigo},2025,1,37\n";
        $payload = $this->engineResult();
        $payload['modo_datos'] = 'prueba_funcional';
        Process::fake(function (PendingProcess $process) use ($payload) {
            $paths = $this->paths($process);
            $input = json_decode(file_get_contents($paths['input']), true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount(1, $input['serie']);
            $this->assertSame(100.0, (float) $input['serie'][0]['total_activos']);
            $this->assertSame(2, $input['serie'][0]['iglesias_reportadas']);
            $this->assertGreaterThan(0, $input['serie'][0]['registros_sinteticos']);
            file_put_contents($paths['output'], json_encode($payload, JSON_THROW_ON_ERROR));

            return Process::result();
        });

        $response = $this->actingAs($district)->withSession(['_token' => 'demo-csrf-token'])->post(route('prediccion.probar-csv'), [
            '_token' => 'demo-csrf-token',
            'archivo_prueba' => UploadedFile::fake()->createWithContent('demo.csv', $csv),
            'horizonte' => 1,
        ]);

        $response->assertOk()
            ->assertViewIs('prediccion.resultado')
            ->assertViewHas('prediccion', fn (Prediccion $prediction): bool => $prediction->modo_datos === 'prueba_funcional')
            ->assertSee('datos sintéticos');
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('--input-json', $process->command, true), 1);
        $this->assertDatabaseCount('predicciones', 0);
        $this->assertDatabaseCount('prediccion_valores', 0);
        $this->assertDatabaseCount('conteos_membresia', 1);
        $this->assertDatabaseHas('conteos_membresia', [
            'id' => $existingCount->id, 'total_activos' => 707, 'es_sintetico' => false,
        ]);
    }

    public function test_demo_csv_rejects_duplicate_church_month_without_running_the_engine(): void
    {
        $this->app->instance('env', 'local');
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->create(['codigo' => 'IG-001']);
        $csv = "serie_prueba,codigo_iglesia,anio,mes,total_activos\n"
            ."sintetico,{$church->codigo},2025,1,63\n"
            ."sintetico,{$church->codigo},2025,1,64\n";
        Process::fake();

        $response = $this->actingAs($district)->withSession(['_token' => 'demo-csrf-token'])->post(route('prediccion.probar-csv'), [
            '_token' => 'demo-csrf-token',
            'archivo_prueba' => UploadedFile::fake()->createWithContent('demo.csv', $csv),
            'horizonte' => 1,
        ]);

        $response->assertRedirect()->assertSessionHasErrors('archivo_prueba');
        Process::assertNothingRan();
        $this->assertDatabaseCount('conteos_membresia', 0);
        $this->assertDatabaseCount('predicciones', 0);
    }

    public function test_demo_csv_is_unavailable_outside_local_environment(): void
    {
        $district = User::factory()->distrito()->create();

        $this->actingAs($district)->post('/prediccion/probar-csv')->assertNotFound();
    }

    public function test_engine_exception_removes_temporary_files_and_persists_no_prediction(): void
    {
        $district = User::factory()->distrito()->create();
        $paths = [];
        Process::fake(function (PendingProcess $process) use (&$paths) {
            $paths = $this->paths($process);
            file_put_contents($paths['output'], '{');

            throw new RuntimeException('Fallo controlado del proceso');
        });

        $this->actingAs($district)->post(route('prediccion.ejecutar'), ['horizonte' => 1])
            ->assertRedirect(route('prediccion.index'))
            ->assertSessionHas('error', 'La evaluación no pudo completarse. No se registró un pronóstico.');

        $this->assertDatabaseCount('predicciones', 0);
        $this->assertFileDoesNotExist($paths['input']);
        $this->assertFileDoesNotExist($paths['output']);
    }

    public function test_incomplete_success_payload_does_not_create_a_prediction(): void
    {
        $district = User::factory()->distrito()->create();
        Process::fake(function (PendingProcess $process) {
            file_put_contents($this->paths($process)['output'], json_encode(['estado' => 'evaluado']));

            return Process::result();
        });

        $this->actingAs($district)->post(route('prediccion.ejecutar'), ['horizonte' => 1])
            ->assertRedirect(route('prediccion.index'))
            ->assertSessionHas('error', 'El resultado del motor está incompleto. No se registró un pronóstico.');

        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('--input-json', $process->command, true), 1);
        $this->assertDatabaseCount('predicciones', 0);
    }

    /** @return array{input: string, output: string} */
    private function paths(PendingProcess $process): array
    {
        return [
            'input' => $process->command[array_search('--input-json', $process->command, true) + 1],
            'output' => $process->command[array_search('--output', $process->command, true) + 1],
        ];
    }

    /** @return array<string, mixed> */
    private function engineResult(): array
    {
        $comparison = [];
        foreach (['holt', 'ultimo_valor', 'suavizamiento_simple', 'regresion_lineal'] as $method) {
            $comparison[] = ['metodo' => $method, 'nombre_metodo' => $method, 'mae' => 2, 'rmse' => 3];
        }

        return [
            'estado' => 'evaluado',
            'modo_datos' => 'evaluacion_real',
            'modelo' => 'Holt lineal sin estacionalidad',
            'observaciones' => 'La comparación no presupone superioridad de Holt.',
            'advertencias' => [],
            'parametros' => [
                'alpha' => 0.4, 'beta' => 0.2, 'ultimo_corte' => '2025-01',
                'horizonte_meses' => 1, 'meses_entrenamiento_final' => 21,
            ],
            'metricas' => ['mejor_metodo' => 'ultimo_valor'],
            'evaluacion_temporal' => [
                'evaluacion_completa' => true,
                'protocolo' => ['meses_totales' => 21, 'meses_comprobacion_final' => 1, 'horizonte_por_origen' => 1, 'numero_origenes_desarrollo' => 2],
                'resumen_comprobacion_final' => $comparison,
            ],
            'serie_historica' => [
                ['anio' => 2025, 'mes' => 1, 'periodo' => 'Ene 2025', 'total_activos' => 100, 'iglesias_reportadas' => 24],
            ],
            'pronosticos' => [[
                'anio' => 2025, 'mes' => 2, 'valor_predicho' => 105,
                'intervalo_aproximado_inferior' => null, 'intervalo_aproximado_superior' => null,
                'crecimiento_absoluto' => 5, 'crecimiento_porcentual' => 5,
            ]],
            'pronosticos_por_metodo' => [
                'ultimo_valor' => [['periodo' => 'Feb 2025', 'valor' => 100.0]],
                'suavizamiento_simple' => [['periodo' => 'Feb 2025', 'valor' => 101.0]],
                'regresion_lineal' => [['periodo' => 'Feb 2025', 'valor' => 106.0]],
            ],
            'trazabilidad' => ['version_serie_sha256' => str_repeat('a', 64)],
        ];
    }
}
