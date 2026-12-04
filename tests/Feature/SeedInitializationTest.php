<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedInitializationTest extends TestCase
{
    use RefreshDatabase;

    public function test_initialization_uses_declared_circuits_without_inventing_membership_counts(): void
    {
        $this->seed();
        $this->assertDatabaseCount('circuitos', 4);
        $this->assertDatabaseHas('circuitos', ['codigo' => 'C-AMB', 'nombre' => 'Circuito Ambañá']);
        $this->assertDatabaseCount('iglesias', 24);
        $this->assertSame([
            'C-AMB' => 7,
            'C-CAR' => 6,
            'C-ESC' => 5,
            'C-PAC' => 6,
        ], Circuito::query()->orderBy('codigo')->withCount('iglesias')->pluck('iglesias_count', 'codigo')->all());
        $this->assertDatabaseHas('iglesias', ['codigo' => 'IG-001', 'nombre' => 'El Pescador', 'localidad' => 'Carabuco']);
        $this->assertDatabaseHas('iglesias', ['codigo' => 'IG-018', 'nombre' => 'Misionero de Cristo', 'localidad' => 'Suncallo']);
        $this->assertDatabaseCount('conteos_membresia', 0);
        $this->assertDatabaseCount('miembros', 0);
    }

    public function test_reseeding_preserves_institutional_names_and_existing_access(): void
    {
        $this->seed();
        $church = Iglesia::where('codigo', 'IG-001')->firstOrFail();
        $church->update(['nombre' => 'Denominación institucional confirmada']);
        $circuit = Circuito::where('codigo', 'C-CAR')->firstOrFail();
        $circuit->update(['nombre' => 'Denominación conservada']);
        $user = User::where('email', config('sigem.seed_admin_email'))->firstOrFail();
        $user->update(['password' => 'nueva-clave-institucional', 'estado' => 'inactivo']);
        $this->seed();
        $this->assertDatabaseCount('iglesias', 24);
        $this->assertSame('Denominación institucional confirmada', $church->fresh()->nombre);
        $this->assertSame('Denominación conservada', $circuit->fresh()->nombre);
        $this->assertSame('inactivo', $user->fresh()->estado);
        $this->assertTrue(Hash::check('nueva-clave-institucional', $user->fresh()->password));
    }
}
