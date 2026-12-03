<?php

namespace Database\Factories;

use App\Models\AsistenciaMensual;
use App\Models\Iglesia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AsistenciaMensual>
 */
class AsistenciaMensualFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'iglesia_id' => Iglesia::factory(),
            'anio' => 2025,
            'mes' => fake()->numberBetween(1, 12),
            'total_asistencias' => 180,
            'numero_reuniones' => 4,
            'fecha_registro' => '2025-12-31',
            'fuente_datos' => 'registro de asistencia autorizado',
            'es_sintetico' => false,
        ];
    }
}
