<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(CatalogoDistritalSeeder::class);

        User::query()->firstOrCreate(['email' => config('sigem.seed_admin_email')], [
            'name' => 'Administrador de Plataforma Kollasuyo',
            'password' => config('sigem.seed_admin_password'),
            'rol' => 'admin',
            'estado' => 'activo',
        ]);
    }
}
