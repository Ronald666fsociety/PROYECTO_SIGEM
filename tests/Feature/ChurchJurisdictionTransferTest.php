<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\Comunicacion;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ChurchJurisdictionTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_church_transfer_updates_local_jurisdiction_revokes_mobile_access_and_keeps_history(): void
    {
        $oldCircuit = Circuito::factory()->create();
        $newCircuit = Circuito::factory()->create();
        $church = Iglesia::factory()->for($oldCircuit, 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $oldCircuit->id]);
        $coordinator = User::factory()->distrito()->create();
        $history = ConteoMembresia::factory()->for($church, 'iglesia')->create(['total_activos' => 42]);
        $oldCircular = $this->circular($coordinator, $local, $oldCircuit);
        $oldToken = $this->login($local);
        $this->withToken($oldToken)->getJson('/api/v1/circulares/'.$oldCircular->id)->assertOk();

        $this->actingAs($coordinator, 'web')->put(route('iglesias.update', $church), [
            'circuito_id' => $newCircuit->id, 'nombre' => $church->nombre, 'codigo' => $church->codigo, 'estado' => 'activo',
        ])->assertRedirect(route('iglesias.show', $church));

        $this->assertSame($newCircuit->id, $local->fresh()->circuito_id);
        $this->assertNull($local->fresh()->mobile_token_hash);
        $this->assertDatabaseHas('conteos_membresia', ['id' => $history->id, 'iglesia_id' => $church->id, 'total_activos' => 42]);
        $this->assertDatabaseHas('comunicaciones', ['id' => $oldCircular->id, 'circuito_id' => $oldCircuit->id]);
        Auth::forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/me')->assertUnauthorized();

        $newCircular = $this->circular($coordinator, $local, $newCircuit);
        $newToken = $this->login($local->fresh());
        $this->withToken($newToken)->getJson('/api/v1/circulares/'.$oldCircular->id)->assertForbidden();
        $this->withToken($newToken)->getJson('/api/v1/circulares/'.$newCircular->id)->assertOk();
    }

    public function test_local_circular_scope_follows_its_church_even_with_stale_legacy_circuit_assignment(): void
    {
        $oldCircuit = Circuito::factory()->create();
        $currentCircuit = Circuito::factory()->create();
        $church = Iglesia::factory()->for($currentCircuit, 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $oldCircuit->id]);
        $coordinator = User::factory()->distrito()->create();
        $oldCircular = $this->circular($coordinator, $local, $oldCircuit);
        $currentCircular = $this->circular($coordinator, $local, $currentCircuit);
        $token = $this->login($local);
        $this->withToken($token)->getJson('/api/v1/circulares')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $currentCircular->id);
        $this->withToken($token)->getJson('/api/v1/circulares/'.$oldCircular->id)->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/circulares/'.$currentCircular->id)->assertOk();
    }

    private function login(User $user): string
    {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('token');
    }

    private function circular(User $coordinator, User $recipient, Circuito $circuit): Comunicacion
    {
        $circular = Comunicacion::create([
            'remitente_id' => $coordinator->id, 'tipo' => 'circular', 'nivel' => 'circuito', 'circuito_id' => $circuit->id,
            'titulo' => 'Circular de circuito', 'contenido' => 'Contenido institucional', 'estado' => 'enviada', 'fecha_envio' => now(), 'prioridad' => 'normal',
        ]);
        $circular->destinatarios()->create(['destinatario_id' => $recipient->id]);

        return $circular;
    }
}
