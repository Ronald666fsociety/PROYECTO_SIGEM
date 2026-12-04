<?php

namespace Database\Seeders;

use App\Models\Circuito;
use App\Models\Iglesia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CatalogoDistritalSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $catalogo = [
                'C-CAR' => ['Circuito Carabuco', [
                    1 => ['El Pescador', 'Carabuco'],
                    2 => ['Amor de Cristo', 'Chaguaya'],
                    3 => ['Filadelfia', 'Quiascapa'],
                    4 => ['Betzam', 'Quilima'],
                    5 => ['Fe Samaritana', 'Omacuyo'],
                    6 => ['Arca de Noé', 'Villa Molino'],
                ]],
                'C-AMB' => ['Circuito Ambañá', [
                    7 => ['Estrella de Belén', 'Mollipongo'],
                    8 => ['Dios Viviente', 'Chillcani'],
                    9 => ['Camino de Salvación', 'Ambañá'],
                    10 => ['Roca y Fiel', 'Titijoni'],
                    11 => ['Mojca huma / Agua viva', null],
                    12 => ['Centro Sinaí', 'Lluch’ini'],
                    18 => ['Misionero de Cristo', 'Suncallo'],
                ]],
                'C-ESC' => ['Circuito Escoma', [
                    13 => ['Galilea', 'Gran Puni'],
                    14 => ['Nueva Jerusalén', 'Escoma'],
                    15 => ['Israel', 'Villa Puni'],
                    16 => ['Sembrador', 'Yocallata'],
                    17 => ['El Salvador', 'Cala Cala'],
                ]],
                'C-PAC' => ['Circuito Puerto Acosta', [
                    19 => ['El Buen Camino', 'Juppi Grande'],
                    20 => ['Nueva Jerusalén', 'Parajachi'],
                    21 => ['Nueva Jerusalén', 'Pichari'],
                    22 => ['Pasuja Belén', null],
                    23 => ['Dios es Amor', 'Puerto Acosta'],
                    24 => ['El Buen Pastor', 'Iquipuni'],
                ]],
            ];

            foreach ($catalogo as $codigo => [$nombre, $iglesias]) {
                $circuito = Circuito::query()->firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'estado' => 'activo']);

                foreach ($iglesias as $numero => [$denominacion, $localidad]) {
                    Iglesia::query()->firstOrCreate(['codigo' => sprintf('IG-%03d', $numero)], [
                        'circuito_id' => $circuito->id,
                        'nombre' => $denominacion,
                        'localidad' => $localidad,
                        'estado' => 'activo',
                    ]);
                }
            }
        });
    }
}
