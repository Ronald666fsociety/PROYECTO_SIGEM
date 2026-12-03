<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use App\Services\RegistroMembresiaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonthlyRecordWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cut_revision_history_shows_before_and_after_only_within_scope(): void
    {
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id]);
        $unrelated = User::factory()->local()->create();
        $registration = app(RegistroMembresiaService::class);
        $payload = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_activos' => 50];
        $cut = $registration->guardar($local, $payload);
        $registration->guardar($local, [...$payload, 'total_activos' => 57]);

        $url = route('conteos.revisiones', $cut);
        $this->actingAs($local)->get($url)
            ->assertOk()
            ->assertSee('Actualización de borrador')
            ->assertSeeInOrder(['Miembros registrados: 50', 'Miembros registrados: 57'])
            ->assertSee($local->name);

        $this->actingAs($unrelated)->get($url)->assertNotFound();
    }

    public function test_validation_requires_institutional_role_and_preserves_the_accepted_count(): void
    {
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);
        $district = User::factory()->distrito()->create();
        $payload = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_activos' => 50, 'es_sintetico' => false, 'fuente_datos' => 'Padrón autorizado'];
        $this->actingAs($local)->post(route('conteos.store'), $payload)->assertRedirect(route('conteos.index'));
        $count = ConteoMembresia::firstOrFail();
        $this->assertSame('borrador', $count->estado);
        $this->actingAs($local)->patch(route('conteos.validar', $count), ['estado' => 'validado'])->assertForbidden();
        $this->actingAs($district)->patch(route('conteos.validar', $count), ['estado' => 'validado', 'observacion' => 'Contrastado con el padrón'])->assertRedirect(route('conteos.index'));
        $this->assertDatabaseHas('conteos_membresia', ['id' => $count->id, 'estado' => 'validado', 'validado_por' => $district->id]);
        $this->actingAs($local)->post(route('conteos.store'), [...$payload, 'total_activos' => 900])->assertSessionHasErrors('mes');
        $this->assertSame(50, (int) $count->fresh()->total_activos);
        $this->assertDatabaseCount('conteos_membresia_revisiones', 2);
    }

    public function test_validation_preserves_a_closed_count_without_registering_a_new_revision(): void
    {
        $district = User::factory()->distrito()->create();
        $count = ConteoMembresia::factory()->create([
            'anio' => 2025,
            'mes' => 12,
            'total_activos' => 50,
            'estado' => 'cerrado',
        ]);

        $this->actingAs($district)->get(route('conteos.index'))->assertOk()->assertDontSee('Validar corte revisado');
        $this->patch(route('conteos.validar', $count), ['estado' => 'validado'])
            ->assertSessionHasErrors(['estado' => 'Solo se pueden validar cortes en estado borrador.']);

        $this->assertDatabaseHas('conteos_membresia', [
            'id' => $count->id,
            'total_activos' => 50,
            'estado' => 'cerrado',
            'validado_por' => null,
        ]);
        $this->assertDatabaseCount('conteos_membresia_revisiones', 0);
    }

    public function test_district_summary_requires_the_same_churches_even_when_the_monthly_counts_match(): void
    {
        $district = User::factory()->distrito()->create();
        $circuit = Circuito::factory()->create();
        $churches = Iglesia::factory()->count(24)->for($circuit, 'circuito')->create();
        $replacementChurch = Iglesia::factory()->for($circuit, 'circuito')->create(['estado' => 'inactivo']);
        foreach ([1, 2] as $month) {
            foreach ($churches as $church) {
                ConteoMembresia::factory()->for($church, 'iglesia')->create([
                    'anio' => 2025,
                    'mes' => $month,
                    'estado' => 'validado',
                ]);
            }
        }

        $this->actingAs($district)->get(route('conteos.index'))->assertOk()->assertViewHas(
            'resumenCompuerta',
            fn (array $summary): bool => $summary['cobertura_completa'] && $summary['iglesias_esperadas'] === 24,
        );

        ConteoMembresia::where('anio', 2025)->where('mes', 2)->where('iglesia_id', $churches->first()->id)
            ->update(['iglesia_id' => $replacementChurch->id]);

        $this->get(route('conteos.index'))->assertOk()->assertViewHas(
            'resumenCompuerta',
            fn (array $summary): bool => ! $summary['cobertura_completa'] && $summary['total_meses'] === 2,
        );
    }

    public function test_historical_import_does_not_replace_validated_rows_or_partially_import(): void
    {
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $count = ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 12, 'total_activos' => 50, 'estado' => 'validado', 'es_sintetico' => false]);
        $csv = "codigo_iglesia,anio,mes,total_activos,estado\n{$church->codigo},2025,11,40,validado\n{$church->codigo},2025,12,900,validado\n";
        $this->actingAs($district)->post(route('conteos.procesar-importar'), [
            'archivo_csv' => UploadedFile::fake()->createWithContent('historia.csv', $csv),
            'fuente_datos' => 'Archivo distrital', 'version_datos' => 'v1', 'confirmacion_origen' => '1', 'reemplazar_existentes' => '1',
        ])->assertSessionHasErrors('archivo_csv');
        $this->assertDatabaseCount('conteos_membresia', 1);
        $this->assertSame(50, (int) $count->fresh()->total_activos);
    }

    public function test_template_does_not_supply_fictitious_membership_numbers(): void
    {
        $district = User::factory()->distrito()->create();
        Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $response = $this->actingAs($district)->get(route('conteos.plantilla'))->assertOk();
        $lines = preg_split('/\r?\n/', trim($response->streamedContent()));
        $header = str_getcsv(ltrim(array_shift($lines), "\xEF\xBB\xBF"));
        foreach ($lines as $line) {
            $row = array_combine($header, str_getcsv($line));
            $this->assertSame('', $row['total_activos']);
            $this->assertSame('', $row['estado']);
        }
    }

    public function test_synthetic_history_requires_a_distinct_explicit_replacement_permission(): void
    {
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $count = ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 12, 'total_activos' => 999, 'estado' => 'cerrado', 'es_sintetico' => true]);
        $csv = "codigo_iglesia,anio,mes,total_activos,estado\n{$church->codigo},2025,12,42,validado\n";
        $this->actingAs($district)->post(route('conteos.procesar-importar'), [
            'archivo_csv' => UploadedFile::fake()->createWithContent('historia.csv', $csv),
            'fuente_datos' => 'Archivo distrital autorizado', 'version_datos' => 'v1', 'confirmacion_origen' => '1', 'reemplazar_existentes' => '1',
        ])->assertSessionHasErrors('archivo_csv');
        $this->assertSame(999, (int) $count->fresh()->total_activos);
        $this->assertTrue($count->fresh()->es_sintetico);
        $this->assertDatabaseCount('conteos_membresia_revisiones', 0);
    }

    public function test_authorized_real_import_replaces_only_synthetic_history_and_keeps_its_audit(): void
    {
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $count = ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 12, 'total_activos' => 999, 'estado' => 'validado', 'es_sintetico' => true]);
        app(RegistroMembresiaService::class)->registrarRevision($count, null, $district, 'Prueba anterior');
        $csv = "codigo_iglesia,anio,mes,total_activos,estado\n{$church->codigo},2025,12,42,validado\n";
        $this->actingAs($district)->post(route('conteos.procesar-importar'), [
            'archivo_csv' => UploadedFile::fake()->createWithContent('historia.csv', $csv),
            'fuente_datos' => 'Archivo distrital autorizado', 'version_datos' => 'v1', 'confirmacion_origen' => '1', 'reemplazar_sinteticos' => '1',
        ])->assertRedirect(route('conteos.index'));
        $this->assertDatabaseCount('conteos_membresia', 1);
        $this->assertSame(42, (int) $count->fresh()->total_activos);
        $this->assertFalse($count->fresh()->es_sintetico);
        $this->assertDatabaseCount('conteos_membresia_revisiones', 2);
        $revision = DB::table('conteos_membresia_revisiones')->orderByDesc('id')->first();
        $this->assertSame(999, json_decode($revision->datos_anteriores, true)['total_activos']);
        $this->assertTrue((bool) json_decode($revision->datos_anteriores, true)['es_sintetico']);
        $this->assertSame(42, json_decode($revision->datos_nuevos, true)['total_activos']);
    }

    public function test_synthetic_replacement_rolls_back_when_an_accepted_real_cut_conflicts(): void
    {
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $synthetic = ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 11, 'total_activos' => 999, 'estado' => 'cerrado', 'es_sintetico' => true]);
        ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 12, 'total_activos' => 50, 'estado' => 'validado', 'es_sintetico' => false]);
        $csv = "codigo_iglesia,anio,mes,total_activos,estado\n{$church->codigo},2025,11,42,validado\n{$church->codigo},2025,12,43,validado\n";
        $this->actingAs($district)->post(route('conteos.procesar-importar'), [
            'archivo_csv' => UploadedFile::fake()->createWithContent('historia.csv', $csv),
            'fuente_datos' => 'Archivo distrital autorizado', 'version_datos' => 'v1', 'confirmacion_origen' => '1', 'reemplazar_sinteticos' => '1', 'reemplazar_existentes' => '1',
        ])->assertSessionHasErrors('archivo_csv');
        $this->assertSame(999, (int) $synthetic->fresh()->total_activos);
        $this->assertTrue($synthetic->fresh()->es_sintetico);
        $this->assertDatabaseHas('conteos_membresia', ['anio' => 2025, 'mes' => 12, 'total_activos' => 50, 'es_sintetico' => false]);
        $this->assertDatabaseCount('conteos_membresia_revisiones', 0);
    }

    public function test_local_summary_does_not_expose_other_church_months(): void
    {
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $other = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);
        ConteoMembresia::factory()->for($other, 'iglesia')->create(['anio' => 2023, 'mes' => 1, 'estado' => 'validado']);
        $this->actingAs($local)->get(route('conteos.index'))->assertOk()
            ->assertViewHas('totalMesesDistritales', 0)->assertViewHas('anios', fn ($years) => $years->isEmpty());
    }

    public function test_web_draft_correction_preserves_omissions_and_honors_explicit_zero(): void
    {
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $base = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 11, 'total_activos' => 7];
        $this->actingAs($district)->post(route('conteos.store'), [
            ...$base,
            'total_inactivos' => 3, 'total_nuevos' => 2, 'total_bajas' => 1,
            'fecha_corte' => '2025-11-20', 'es_sintetico' => false,
            'fuente_datos' => 'Registro de prueba', 'version_datos' => 'prueba-2',
        ])->assertRedirect(route('conteos.index'));

        $this->post(route('conteos.store'), [...$base, 'total_activos' => 8, 'total_bajas' => 0])
            ->assertRedirect(route('conteos.index'));

        $this->assertDatabaseHas('conteos_membresia', [
            'iglesia_id' => $church->id, 'total_activos' => 8, 'total_inactivos' => 3, 'total_nuevos' => 2,
            'total_bajas' => 0, 'total_transferidos' => 0, 'es_sintetico' => false,
            'fuente_datos' => 'Registro de prueba', 'version_datos' => 'prueba-2',
        ]);
        $this->assertSame('2025-11-20', ConteoMembresia::sole()->fecha_corte->toDateString());
        $this->assertDatabaseCount('conteos_membresia_revisiones', 2);
    }
}
