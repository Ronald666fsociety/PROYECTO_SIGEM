<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OrganizationAndReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_district_can_manage_circuits_and_churches(): void
    {
        $district = User::factory()->distrito()->create();

        $this->actingAs($district)->post(route('circuitos.store'), [
            'nombre' => 'Circuito Central',
            'codigo' => 'CEN-01',
            'estado' => 'activo',
        ])->assertRedirect(route('circuitos.index'));

        $circuit = Circuito::where('codigo', 'CEN-01')->firstOrFail();
        $this->actingAs($district)->post(route('iglesias.store'), [
            'circuito_id' => $circuit->id,
            'nombre' => 'Iglesia Central',
            'codigo' => 'IG-CEN',
            'estado' => 'activo',
        ])->assertRedirect();

        $this->assertDatabaseHas('iglesias', ['codigo' => 'IG-CEN', 'circuito_id' => $circuit->id]);
    }

    public function test_local_user_cannot_access_district_organization_management(): void
    {
        $local = User::factory()->local()->create();

        $this->actingAs($local)->get(route('circuitos.index'))->assertForbidden();
        $this->actingAs($local)->get(route('iglesias.create'))->assertForbidden();
    }

    public function test_church_search_filters_by_locality_without_leaving_the_circuit(): void
    {
        $assignedCircuit = Circuito::factory()->create();
        $assignedChurch = Iglesia::factory()->for($assignedCircuit, 'circuito')->create([
            'nombre' => 'Congregación del Puerto', 'localidad' => 'Petro',
        ]);
        Iglesia::factory()->for($assignedCircuit, 'circuito')->create([
            'nombre' => 'Congregación del Valle', 'localidad' => 'Cariquina',
        ]);
        $otherChurch = Iglesia::factory()->create([
            'nombre' => 'Congregación de la Loma', 'localidad' => 'Petro',
        ]);
        $pastor = User::factory()->circuito()->create(['circuito_id' => $assignedCircuit->id]);

        $response = $this->actingAs($pastor)->get(route('iglesias.index', [
            'buscar' => 'petro', 'circuito_id' => $otherChurch->circuito_id,
        ]));

        $response->assertOk()
            ->assertSee($assignedChurch->nombre)
            ->assertDontSee('Congregación del Valle')
            ->assertDontSee($otherChurch->nombre);
    }

    public function test_district_can_filter_churches_from_an_inactive_circuit_card(): void
    {
        $district = User::factory()->distrito()->create();
        $circuit = Circuito::factory()->create(['estado' => 'inactivo']);
        $listedChurch = Iglesia::factory()->for($circuit, 'circuito')->create();
        $otherChurch = Iglesia::factory()->create();
        $url = route('iglesias.index', ['circuito_id' => $circuit->id]);

        $this->actingAs($district)->get(route('circuitos.index'))->assertOk()->assertSee($url);
        $response = $this->get($url);

        $response->assertOk()->assertSee($listedChurch->nombre)->assertDontSee($otherChurch->nombre);
    }

    #[TestWith([false, 'Ene 2025', 'Feb 2025'])]
    #[TestWith([true, 'Feb 2025', 'Ene 2025'])]
    public function test_church_detail_shows_validated_cuts_from_the_current_environment(bool $demo, string $visiblePeriod, string $hiddenPeriod): void
    {
        config(['sigem.demo_mode' => $demo]);
        $church = Iglesia::factory()->create();
        $pastor = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);
        ConteoMembresia::factory()->for($church, 'iglesia')->create([
            'anio' => 2025, 'mes' => 1, 'fecha_corte' => '2025-01-31', 'estado' => 'validado', 'es_sintetico' => false,
        ]);
        ConteoMembresia::factory()->for($church, 'iglesia')->create([
            'anio' => 2025, 'mes' => 2, 'fecha_corte' => '2025-02-28', 'estado' => 'validado', 'es_sintetico' => true,
        ]);

        $response = $this->actingAs($pastor)->get(route('iglesias.show', $church));

        $response->assertOk()->assertSee($visiblePeriod)->assertDontSee($hiddenPeriod);
    }

    public function test_report_only_contains_the_users_jurisdiction(): void
    {
        $circuitA = Circuito::factory()->create();
        $circuitB = Circuito::factory()->create();
        $churchA = Iglesia::factory()->for($circuitA, 'circuito')->create(['nombre' => 'Iglesia Autorizada']);
        $churchB = Iglesia::factory()->for($circuitB, 'circuito')->create(['nombre' => 'Iglesia Restringida']);
        $local = User::factory()->local()->create(['iglesia_id' => $churchA->id, 'circuito_id' => $circuitA->id]);
        ConteoMembresia::factory()->for($churchA, 'iglesia')->create(['anio' => 2025, 'mes' => 12]);
        ConteoMembresia::factory()->for($churchB, 'iglesia')->create(['anio' => 2025, 'mes' => 12]);

        $response = $this->actingAs($local)->get(route('reportes.index', ['anio' => 2025]));

        $response->assertOk()->assertSee('Iglesia Autorizada')->assertDontSee('Iglesia Restringida');
    }
}
