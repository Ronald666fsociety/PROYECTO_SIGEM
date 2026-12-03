<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\Comunicacion;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requires_a_token_and_does_not_accept_a_web_session(): void
    {
        $user = User::factory()->local()->create();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->actingAs($user, 'web')->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_login_stores_only_hash_and_logout_revokes_token(): void
    {
        [$user] = $this->organization();
        $token = $this->login($user);
        $this->assertSame(hash('sha256', $token), $user->fresh()->mobile_token_hash);
        $this->assertNotSame($token, $user->fresh()->mobile_token_hash);
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id)->assertJsonMissingPath('data.password');
        $this->withToken($token)->postJson('/api/v1/logout')->assertNoContent();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_expired_disabled_and_rotated_tokens_are_rejected(): void
    {
        [$user] = $this->organization();
        $token = $this->login($user);
        $this->login($user);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $token = $this->login($user);
        $user->forceFill(['mobile_token_expires_at' => now()->subMinute()])->save();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $token = $this->login($user);
        $user->update(['estado' => 'inactivo']);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_local_api_is_scoped_and_stores_only_own_drafts(): void
    {
        [$user, $church, $other] = $this->organization();
        ConteoMembresia::factory()->for($other, 'iglesia')->create(['anio' => 2025, 'mes' => 12]);
        $token = $this->login($user);
        $this->withToken($token)->getJson('/api/v1/iglesias')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $church->id);
        $this->withToken($token)->getJson('/api/v1/conteos')->assertJsonCount(0, 'data');
        $payload = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_activos' => 45, 'es_sintetico' => true];
        $this->withToken($token)->postJson('/api/v1/conteos', $payload)->assertCreated()->assertJsonPath('data.estado', 'borrador');
        $this->withToken($token)->postJson('/api/v1/conteos', [...$payload, 'iglesia_id' => $other->id])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/conteos', [...$payload, 'estado' => 'validado'])->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->withToken($token)->getJson('/api/v1/prediccion')->assertForbidden();
        $this->assertDatabaseHas('conteos_membresia', ['iglesia_id' => $church->id, 'estado' => 'borrador', 'es_sintetico' => true]);
    }

    public function test_mobile_draft_correction_keeps_quantities_omitted_by_the_client(): void
    {
        [$user, $church] = $this->organization();
        $token = $this->login($user);
        $base = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_activos' => 45];
        $this->withToken($token)->postJson('/api/v1/conteos', [
            ...$base, 'total_transferidos' => 3, 'total_nuevos' => 4,
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/v1/conteos', [
            ...$base, 'total_activos' => 46, 'total_nuevos' => 0,
        ])->assertOk();

        $this->assertDatabaseHas('conteos_membresia', [
            'iglesia_id' => $church->id, 'total_activos' => 46, 'total_transferidos' => 3,
            'total_nuevos' => 0, 'estado' => 'borrador',
        ]);
        $this->assertDatabaseCount('conteos_membresia_revisiones', 2);
    }

    public function test_circuit_role_reads_its_circuit_but_cannot_write(): void
    {
        [, $church] = $this->organization();
        $user = User::factory()->circuito()->create(['circuito_id' => $church->circuito_id]);
        $token = $this->login($user);
        $this->withToken($token)->getJson('/api/v1/iglesias')->assertJsonCount(1, 'data');
        $payload = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_activos' => 45];
        $this->withToken($token)->postJson('/api/v1/conteos', $payload)->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/asistencias', [...$payload, 'total_asistencias' => 90, 'numero_reuniones' => 4])->assertForbidden();
        $this->withToken($token)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->actingAs($user, 'web')->get(route('membresia.create'))->assertForbidden();
    }

    public function test_attendance_does_not_create_a_membership_cut_and_duplicates_are_protected(): void
    {
        [$user, $church] = $this->organization();
        $token = $this->login($user);
        $payload = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_asistencias' => 100, 'numero_reuniones' => 4, 'es_sintetico' => true];
        $this->withToken($token)->postJson('/api/v1/asistencias', $payload)->assertCreated();
        $this->withToken($token)->postJson('/api/v1/asistencias', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('conteos_membresia', 0);
        $this->assertDatabaseCount('asistencias_mensuales', 1);
        $this->withToken($token)->getJson('/api/v1/resumen')->assertJsonPath('data.miembros_registrados', null);
    }

    public function test_local_can_read_only_current_scope_circulars_and_cannot_publish(): void
    {
        [$user, $church, $other] = $this->organization();
        $coordinator = User::factory()->distrito()->create();
        $circular = Comunicacion::create(['remitente_id' => $coordinator->id, 'tipo' => 'circular', 'nivel' => 'iglesia', 'iglesia_id' => $church->id, 'titulo' => 'Corte mensual', 'contenido' => 'Registrar el corte autorizado.', 'estado' => 'enviada', 'fecha_envio' => now(), 'prioridad' => 'normal']);
        $circular->destinatarios()->create(['destinatario_id' => $user->id]);
        $token = $this->login($user);
        $this->withToken($token)->getJson('/api/v1/circulares')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/v1/circulares/'.$circular->id)->assertOk();
        $this->withToken($token)->postJson('/api/v1/circulares/'.$circular->id.'/lectura')->assertOk();
        $this->assertDatabaseHas('comunicacion_destinatarios', ['comunicacion_id' => $circular->id, 'destinatario_id' => $user->id, 'leido' => true]);
        $firstRead = $circular->destinatarios()->sole()->getRawOriginal('fecha_lectura');
        $this->travel(1)->minutes();
        $this->withToken($token)->postJson('/api/v1/circulares/'.$circular->id.'/lectura')->assertOk();
        $this->assertNotNull($firstRead);
        $this->assertSame($firstRead, $circular->destinatarios()->sole()->getRawOriginal('fecha_lectura'));
        $this->actingAs($user, 'web')->get(route('comunicaciones.create'))->assertForbidden();
        $this->actingAs($user, 'web')->post(route('comunicaciones.store'), ['tipo' => 'circular'])->assertForbidden();
        $user->update(['iglesia_id' => $other->id, 'circuito_id' => $other->circuito_id]);
        Auth::forgetGuards();
        $token = $this->login($user);
        $this->withToken($token)->getJson('/api/v1/circulares/'.$circular->id)->assertForbidden();
    }

    public function test_inactive_web_session_is_revoked_on_next_request(): void
    {
        [$user] = $this->organization();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $user->update(['estado' => 'inactivo']);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_current_mobile_summary_uses_the_same_active_church_scope_for_count_and_coverage(): void
    {
        $circuit = Circuito::factory()->create();
        $active = Iglesia::factory()->for($circuit, 'circuito')->create();
        $closed = Iglesia::factory()->for($circuit, 'circuito')->create(['estado' => 'inactivo']);
        $user = User::factory()->circuito()->create(['circuito_id' => $circuit->id]);
        foreach ([[$active, 10], [$closed, 100]] as [$church, $total]) {
            ConteoMembresia::factory()->for($church, 'iglesia')->create(['anio' => 2025, 'mes' => 12, 'total_activos' => $total, 'estado' => 'validado', 'es_sintetico' => false]);
        }
        $token = $this->login($user);
        $this->withToken($token)->getJson('/api/v1/resumen')->assertOk()
            ->assertJsonPath('data.miembros_registrados', 10)
            ->assertJsonPath('data.iglesias_con_corte', 1)
            ->assertJsonPath('data.iglesias_del_ambito', 1);
        $this->withToken($token)->getJson('/api/v1/conteos')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_mobile_api_exposes_signed_note_image_evidence_on_circulars(): void
    {
        Storage::fake('local');

        [$localUser, $church, $other] = $this->organization();
        $unrelated = User::factory()->local()->create(['iglesia_id' => $other->id]);
        $coordinator = User::factory()->distrito()->create();
        $circular = Comunicacion::create([
            'remitente_id' => $coordinator->id,
            'tipo' => 'circular',
            'nivel' => 'iglesia',
            'iglesia_id' => $church->id,
            'titulo' => 'Convocatoria distrital firmada',
            'contenido' => 'Circular con nota física firmada.',
            'estado' => 'enviada',
            'fecha_envio' => now(),
            'prioridad' => 'urgente',
        ]);
        $circular->destinatarios()->create(['destinatario_id' => $localUser->id]);

        $localToken = $this->login($localUser);
        $this->withToken($localToken)
            ->postJson('/api/v1/circulares/'.$circular->id.'/evidencia', [
                'imagen_evidencia' => UploadedFile::fake()->image('evidencia.png'),
            ])
            ->assertForbidden();

        $coordToken = $this->login($coordinator);
        $this->withToken($coordToken)
            ->postJson('/api/v1/circulares/'.$circular->id.'/evidencia', [
                'imagen_evidencia' => UploadedFile::fake()->image('evidencia_firmada.jpg', 600, 800),
            ])
            ->assertOk()
            ->assertJsonPath('data.tiene_imagen', true);

        $circular->refresh();
        Storage::disk('local')->assertExists($circular->imagen_evidencia);
        $attachment = route('api.v1.circulares.archivo', $circular, absolute: false);

        $localToken = $this->login($localUser);
        $this->withToken($localToken)
            ->getJson('/api/v1/circulares')
            ->assertOk()
            ->assertJsonPath('data.0.tiene_imagen', true)
            ->assertJsonPath('data.0.imagen_url', $attachment);

        $this->withToken($localToken)
            ->getJson('/api/v1/circulares/'.$circular->id)
            ->assertOk()
            ->assertJsonPath('data.tiene_imagen', true)
            ->assertJsonPath('data.imagen_url', $attachment)
            ->assertJsonPath('data.remitente_nombre', $coordinator->name);

        $this->withToken($localToken)->get($attachment)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $unrelatedToken = $this->login($unrelated);
        $this->withToken($unrelatedToken)->getJson($attachment)->assertForbidden();
        Auth::forgetGuards();
        $this->flushHeaders()->getJson($attachment)->assertUnauthorized();
    }

    private function login(User $user): string
    {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('token');
    }

    /** @return array{User, Iglesia, Iglesia} */
    private function organization(): array
    {
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $other = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $user = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);

        return [$user, $church, $other];
    }
}
