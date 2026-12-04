<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_and_dashboard_exclude_drafts_and_demo_and_keep_missing_months_null(): void
    {
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);
        foreach ([[1, 50, 'validado', false], [2, 900, 'borrador', false], [3, 800, 'validado', true], [4, 0, 'validado', false]] as [$month, $total, $state, $demo]) {
            ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => $month, 'total_activos' => $total, 'estado' => $state, 'es_sintetico' => $demo]);
        }
        $this->actingAs($local)->get(route('reportes.index', ['anio' => 2025]))->assertOk()
            ->assertViewHas('valoresSerie', fn ($values) => $values->all() === [50, null, null, 0, null, null, null, null, null, null, null, null])
            ->assertViewHas('totalActual', 0);
        $this->actingAs($local)->get(route('dashboard'))->assertOk()->assertViewHas('totalActual', 0)
            ->assertViewHas('serie', fn ($series) => $series->count() === 2);
        $csv = $this->actingAs($local)->get(route('reportes.exportar', ['anio' => 2025]))->assertOk()->streamedContent();
        $this->assertStringNotContainsString(';900;', $csv);
        $this->assertStringNotContainsString(';800;', $csv);
    }

    public function test_empty_scope_has_no_fake_zero_membership(): void
    {
        $local = User::factory()->local()->create();
        $this->actingAs($local)->get(route('dashboard'))->assertOk()->assertViewHas('totalActual', null);
        $this->actingAs($local)->get(route('reportes.index'))->assertOk()->assertViewHas('totalActual', null);
    }

    public function test_demonstration_report_and_dashboard_use_only_validated_demo_counts(): void
    {
        config(['sigem.demo_mode' => true]);
        $church = Iglesia::factory()->create();
        $user = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);

        foreach ([[1, 500, 'validado', false], [2, 33, 'validado', true], [3, 800, 'borrador', true]] as [$month, $total, $state, $demo]) {
            ConteoMembresia::factory()->for($church, 'iglesia')->create([
                'anio' => 2025,
                'mes' => $month,
                'total_activos' => $total,
                'estado' => $state,
                'es_sintetico' => $demo,
            ]);
        }

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertViewHas('totalActual', 33)
            ->assertSee('Entorno de demostración');
        $this->actingAs($user)->get(route('reportes.index'))->assertOk()
            ->assertViewHas('anio', 2025)
            ->assertViewHas('totalActual', 33);
    }

    public function test_yearly_report_preserves_closed_church_history_in_totals_details_and_export(): void
    {
        $circuit = Circuito::factory()->create();
        $active = Iglesia::factory()->for($circuit, 'circuito')->create();
        $closed = Iglesia::factory()->for($circuit, 'circuito')->create(['estado' => 'inactivo']);
        Iglesia::factory()->for($circuit, 'circuito')->create(['estado' => 'inactivo']);
        $other = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create(['estado' => 'inactivo']);
        $user = User::factory()->circuito()->create(['circuito_id' => $circuit->id]);
        foreach ([[$active, 10], [$closed, 100], [$other, 999]] as [$church, $total]) {
            ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 12, 'total_activos' => $total, 'estado' => 'validado', 'es_sintetico' => false]);
        }
        $this->actingAs($user)->get(route('reportes.index', ['anio' => 2025]))->assertOk()
            ->assertViewHas('totalActual', 110)
            ->assertViewHas('iglesiasConDato', 2)
            ->assertViewHas('iglesiasConsideradas', 2)
            ->assertViewHas('cobertura', 100.0)
            ->assertViewHas('valoresSerie', fn ($values) => $values->last() === 110)
            ->assertViewHas('detalle', fn ($rows) => $rows->pluck('iglesia.id')->sort()->values()->all() === collect([$active->id, $closed->id])->sort()->values()->all());
        $csv = $this->actingAs($user)->get(route('reportes.exportar', ['anio' => 2025]))->assertOk()->streamedContent();
        $this->assertStringContainsString($closed->codigo, $csv);
        $this->assertStringContainsString(';100;', $csv);
        $this->assertStringNotContainsString(';999;', $csv);
    }

    public function test_csv_protects_formula_like_text_and_preserves_numeric_fields(): void
    {
        $user = User::factory()->distrito()->create();
        $circuit = Circuito::factory()->create(['nombre' => ' Circuito normal']);
        $church = Iglesia::factory()->for($circuit, 'circuito')->create([
            'nombre' => '=1+1', 'codigo' => '-COD',
        ]);
        ConteoMembresia::factory()->for($church, 'iglesia')->create([
            'anio' => 2025, 'mes' => 12, 'estado' => 'validado', 'es_sintetico' => false,
            'total_activos' => 7, 'fuente_datos' => '+dato',
            'version_datos' => "\tRegistro", 'archivo_origen' => ' @archivo',
        ]);

        $csv = $this->actingAs($user)->get(route('reportes.exportar', ['anio' => 2025]))
            ->assertOk()->streamedContent();
        $fila = str_getcsv(preg_split('/\r?\n/', trim($csv))[1], ';', '"', '');

        $this->assertSame(' Circuito normal', $fila[0]);
        $this->assertSame("'=1+1", $fila[1]);
        $this->assertSame("'-COD", $fila[2]);
        $this->assertSame(['2025', '12', '7'], array_slice($fila, 3, 3));
        $this->assertSame("'+dato", $fila[8]);
        $this->assertSame("'\tRegistro", $fila[9]);
        $this->assertSame("' @archivo", $fila[10]);
    }
}
