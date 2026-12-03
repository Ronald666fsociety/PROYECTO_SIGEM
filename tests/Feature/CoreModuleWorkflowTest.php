<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\Iglesia;
use App\Models\Miembro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreModuleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_user_can_register_and_deactivate_a_member_without_deleting_history(): void
    {
        $circuit = Circuito::factory()->create();
        $church = Iglesia::factory()->for($circuit, 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $circuit->id]);

        $this->actingAs($local)->post(route('membresia.store'), [
            'iglesia_id' => $church->id,
            'nombres' => 'Ana',
            'apellidos' => 'Quispe',
            'categoria' => 'miembro_pleno',
            'fecha_ingreso' => '2025-01-15',
        ])->assertRedirect(route('membresia.index'));

        $member = Miembro::where('nombres', 'Ana')->firstOrFail();
        $this->actingAs($local)->delete(route('membresia.destroy', $member))->assertRedirect(route('membresia.index'));
        $this->assertDatabaseHas('miembros', [
            'id' => $member->id,
            'estado' => 'inactivo',
        ]);
    }

    public function test_monthly_count_records_operational_provenance(): void
    {
        $circuit = Circuito::factory()->create();
        $church = Iglesia::factory()->for($circuit, 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $circuit->id]);

        $this->actingAs($local)->post(route('conteos.store'), [
            'iglesia_id' => $church->id,
            'anio' => 2026,
            'mes' => 9,
            'total_activos' => 80,
            'estado' => 'borrador',
            'es_sintetico' => false,
            'fuente_datos' => 'Corte institucional revisable',
        ])->assertRedirect(route('conteos.index'));

        $this->assertDatabaseHas('conteos_membresia', [
            'iglesia_id' => $church->id,
            'anio' => 2026,
            'mes' => 9,
            'fuente_datos' => 'Corte institucional revisable',
            'estado' => 'borrador',
            'es_sintetico' => false,
            'registrado_por' => $local->id,
        ]);
    }

    public function test_district_can_assign_a_local_responsible_user(): void
    {
        $district = User::factory()->distrito()->create();
        $circuit = Circuito::factory()->create();
        $church = Iglesia::factory()->for($circuit, 'circuito')->create();

        $this->actingAs($district)->post(route('usuarios.store'), [
            'name' => 'Pastora Responsable',
            'email' => 'responsable@sigem.test',
            'password' => 'clave-segura',
            'rol' => 'local',
            'iglesia_id' => $church->id,
            'telefono' => '70000000',
        ])->assertRedirect(route('usuarios.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'responsable@sigem.test',
            'rol' => 'local',
            'iglesia_id' => $church->id,
            'circuito_id' => $circuit->id,
        ]);
        $this->assertDatabaseHas('iglesias', [
            'id' => $church->id,
            'pastor_nombre' => 'Pastora Responsable',
        ]);
    }

    public function test_edit_requires_one_active_district_account_and_allows_a_valid_replacement(): void
    {
        $administrator = User::factory()->admin()->create();
        $circuit = Circuito::factory()->create();
        $identity = ['name' => $administrator->name, 'email' => $administrator->email];

        $this->actingAs($administrator)->put(route('usuarios.update', $administrator), [
            ...$identity, 'rol' => 'admin', 'estado' => 'inactivo',
        ])->assertSessionHasErrors('estado');
        $this->put(route('usuarios.update', $administrator), [
            ...$identity, 'rol' => 'circuito', 'circuito_id' => $circuit->id, 'estado' => 'activo',
        ])->assertSessionHasErrors('estado');

        $this->assertDatabaseHas('users', ['id' => $administrator->id, 'rol' => 'admin', 'estado' => 'activo']);

        $replacement = User::factory()->distrito()->create();
        $this->actingAs($replacement)->put(route('usuarios.update', $administrator), [
            ...$identity, 'rol' => 'admin', 'estado' => 'inactivo',
        ])->assertRedirect(route('usuarios.index'));

        $this->assertDatabaseHas('users', ['id' => $administrator->id, 'estado' => 'inactivo']);
        $this->assertDatabaseHas('users', ['id' => $replacement->id, 'estado' => 'activo']);
    }

    public function test_district_cannot_register_a_member_in_an_inactive_church(): void
    {
        $district = User::factory()->distrito()->create();
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create(['estado' => 'inactivo']);

        $this->actingAs($district)->post(route('membresia.store'), [
            'iglesia_id' => $church->id,
            'nombres' => 'Persona',
            'apellidos' => 'De prueba',
            'categoria' => 'miembro_pleno',
        ])->assertForbidden();

        $this->assertDatabaseCount('miembros', 0);
    }

    public function test_district_cannot_move_a_member_to_an_inactive_church(): void
    {
        $district = User::factory()->distrito()->create();
        $member = Miembro::factory()->create();
        $inactiveChurch = Iglesia::factory()->create(['estado' => 'inactivo']);

        $this->actingAs($district)->put(route('membresia.update', $member), [
            'iglesia_id' => $inactiveChurch->id,
            'nombres' => $member->nombres,
            'apellidos' => $member->apellidos,
            'categoria' => $member->categoria,
            'estado' => 'activo',
        ])->assertForbidden();

        $this->assertDatabaseHas('miembros', ['id' => $member->id, 'iglesia_id' => $member->iglesia_id]);
    }

    public function test_circuit_member_list_applies_its_church_filter_and_preserves_it_in_pagination(): void
    {
        $circuit = Circuito::factory()->create();
        $church = Iglesia::factory()->for($circuit, 'circuito')->create();
        $otherChurch = Iglesia::factory()->for($circuit, 'circuito')->create();
        $user = User::factory()->circuito()->create(['circuito_id' => $circuit->id]);
        Miembro::factory()->count(21)->for($church, 'iglesia')->create();
        Miembro::factory()->for($otherChurch, 'iglesia')->create();

        $response = $this->actingAs($user)->get(route('membresia.index', [
            'iglesia_id' => $church->id,
            'estado' => 'activo',
        ]))->assertOk();

        $members = $response->viewData('miembros');
        $this->assertSame(21, $members->total());
        $this->assertSame([$church->id], $members->getCollection()->pluck('iglesia_id')->unique()->values()->all());
        parse_str((string) parse_url($members->nextPageUrl(), PHP_URL_QUERY), $filters);
        $this->assertSame(['iglesia_id' => (string) $church->id, 'estado' => 'activo', 'page' => '2'], $filters);
    }
}
