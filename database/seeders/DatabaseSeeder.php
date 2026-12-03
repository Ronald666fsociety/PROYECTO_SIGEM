<?php

namespace Database\Seeders;

use App\Models\Circuito;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $circuitos = [
            ['codigo' => 'C-CAR', 'nombre' => 'Circuito Carabuco'],
            ['codigo' => 'C-AMB', 'nombre' => 'Circuito Ambana'],
            ['codigo' => 'C-ESC', 'nombre' => 'Circuito Escoma'],
            ['codigo' => 'C-PAC', 'nombre' => 'Circuito Puerto Acosta'],
        ];

        foreach ($circuitos as $index => $data) {
            $circuito = Circuito::query()->firstOrCreate(['codigo' => $data['codigo']], [...$data, 'estado' => 'activo']);
            for ($position = 1; $position <= 6; $position++) {
                $codigo = sprintf('IG-%03d', $index * 6 + $position);
                Iglesia::query()->firstOrCreate(['codigo' => $codigo], [
                    'circuito_id' => $circuito->id,
                    'nombre' => 'Iglesia pendiente de identificación '.$codigo,
                    'estado' => 'activo',
                ]);
            }
        }

        User::query()->firstOrCreate(['email' => config('sigem.seed_admin_email')], [
            'name' => 'Administrador de Plataforma Kollasuyo',
            'password' => config('sigem.seed_admin_password'),
            'rol' => 'admin',
            'estado' => 'activo',
        ]);
    }
}
