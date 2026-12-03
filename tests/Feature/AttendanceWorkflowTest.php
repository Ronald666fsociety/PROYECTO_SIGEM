<?php

namespace Tests\Feature;

use App\Models\Circuito;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_attendance_registers_separately_and_rejects_future_months(): void
    {
        $church = Iglesia::factory()->for(Circuito::factory(), 'circuito')->create();
        $local = User::factory()->local()->create(['iglesia_id' => $church->id, 'circuito_id' => $church->circuito_id]);
        $payload = ['iglesia_id' => $church->id, 'anio' => 2025, 'mes' => 12, 'total_asistencias' => 200, 'numero_reuniones' => 4, 'es_sintetico' => false, 'fuente_datos' => 'Registro de reuniones'];
        $this->actingAs($local)->post(route('asistencias.store'), $payload)->assertRedirect(route('asistencias.index'));
        $this->assertDatabaseHas('asistencias_mensuales', ['iglesia_id' => $church->id, 'total_asistencias' => 200, 'es_sintetico' => false]);
        $this->assertDatabaseCount('conteos_membresia', 0);
        $future = now()->addMonth();
        $this->actingAs($local)->post(route('asistencias.store'), [...$payload, 'anio' => $future->year, 'mes' => $future->month])->assertSessionHasErrors('mes');
        $this->assertDatabaseCount('asistencias_mensuales', 1);

        $this->actingAs($local)->get(route('asistencias.index'))->assertOk()->assertSee('200');
    }
}
