<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_starts_with_an_empty_masked_password_and_a_visibility_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('type="password"', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('Mostrar contraseña')
            ->assertDontSee('name="password" value=', false);
    }

    public function test_web_session_returns_to_login_after_a_password_change(): void
    {
        $user = User::factory()->distrito()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $user->update(['password' => 'Nueva-clave-de-prueba']);

        $this->actingAs($user->refresh())->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('login'), [
                'email' => 'usuario@ejemplo.test',
                'password' => 'incorrecta',
            ])->assertSessionHasErrors('email');
        }

        $this->post(route('login'), [
            'email' => 'usuario@ejemplo.test',
            'password' => 'incorrecta',
        ])->assertTooManyRequests();
    }
}
