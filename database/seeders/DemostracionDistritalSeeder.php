<?php

namespace Database\Seeders;

use App\Models\AsistenciaMensual;
use App\Models\Comunicacion;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\Miembro;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class DemostracionDistritalSeeder extends Seeder
{
    private const Fuente = 'Demostración · datos simulados';

    public function run(): void
    {
        if (! app()->isLocal() || ! config('sigem.demo_mode') || DB::connection()->getDatabaseName() !== 'kollasuyo_demostracion') {
            throw new LogicException('La carga de demostración solo se ejecuta en la base local kollasuyo_demostracion.');
        }

        DB::transaction(function (): void {
            $admin = User::query()->where('rol', 'admin')->where('estado', 'activo')->firstOrFail();
            $iglesias = Iglesia::query()->orderBy('codigo')->get();
            if ($iglesias->count() !== 24) {
                throw new LogicException('La demostración requiere un catálogo de 24 iglesias.');
            }

            $primeraIglesia = $iglesias->first();
            $roles = [
                ['email' => 'distrito@demo.example', 'name' => 'Coordinación de demostración', 'rol' => 'distrito'],
                ['email' => 'circuito@demo.example', 'name' => 'Circuito de demostración', 'rol' => 'circuito', 'circuito_id' => $primeraIglesia->circuito_id],
                ['email' => 'local@demo.example', 'name' => 'Pastor local de demostración', 'rol' => 'local', 'iglesia_id' => $primeraIglesia->id],
            ];
            $destinatarios = [];
            foreach ($roles as $rol) {
                $destinatarios[] = User::query()->firstOrCreate(['email' => $rol['email']], [
                    ...$rol,
                    'password' => Str::password(28),
                    'estado' => 'activo',
                ])->id;
            }

            foreach ($iglesias as $indice => $iglesia) {
                $this->poblarIglesia($iglesia, $admin, $indice);
            }

            $circular = Comunicacion::query()->firstOrCreate(
                ['titulo' => 'Demostración · envío de cortes mensuales'],
                [
                    'remitente_id' => $admin->id,
                    'tipo' => 'circular',
                    'nivel' => 'distrito',
                    'contenido' => 'Mensaje simulado. Revisar el corte de cada iglesia y registrar la asistencia en el apartado correspondiente.',
                    'prioridad' => 'normal',
                    'estado' => 'enviada',
                    'fecha_envio' => now(),
                ],
            );
            foreach ($destinatarios as $destinatario) {
                $circular->destinatarios()->firstOrCreate(['destinatario_id' => $destinatario]);
            }
        });
    }

    private function poblarIglesia(Iglesia $iglesia, User $admin, int $indice): void
    {
        $inicio = CarbonImmutable::create(2023, 1, 1);
        $ultimoTotal = 0;
        for ($periodo = 0; $periodo < 36; $periodo++) {
            $mes = $inicio->addMonths($periodo);
            $corte = $mes->endOfMonth()->toDateString();
            $clave = ['iglesia_id' => $iglesia->id, 'anio' => $mes->year, 'mes' => $mes->month];

            // Simula crecimiento gradual, un cambio posterior en la pendiente y variación local.
            $nivel = 23 + ($indice * 29 % 37);
            $tendencia = intdiv($periodo + $indice % 5, 7) + intdiv(max(0, $periodo - 16) * (3 + $indice % 3), 10);
            $variacion = (($periodo * 17 + $indice * 31 + intdiv($periodo, 3) * 13) % 7) - 3;
            $ultimoTotal = $nivel + $tendencia + $variacion;

            ConteoMembresia::query()->firstOrCreate($clave, [
                'fecha_corte' => $corte,
                'total_activos' => $ultimoTotal,
                'estado' => 'validado',
                'es_sintetico' => true,
                'fuente_datos' => self::Fuente,
                'version_datos' => 'demo-2023-2025-v1',
                'registrado_por' => $admin->id,
                'validado_por' => $admin->id,
                'fecha_validacion' => $corte,
            ]);

            if ($periodo >= 24) {
                $reuniones = $mes->daysInMonth === 31 ? 5 : 4;
                AsistenciaMensual::query()->firstOrCreate($clave, [
                    'total_asistencias' => $reuniones * ((int) round($ultimoTotal * .6) + $indice % 8),
                    'numero_reuniones' => $reuniones,
                    'registrado_por' => $admin->id,
                    'fecha_registro' => $corte,
                    'fuente_datos' => self::Fuente,
                    'es_sintetico' => true,
                ]);
            }
        }

        $categorias = ['miembro_pleno', 'miembro_pleno', 'miembro_preparatorio', 'simpatizante', 'nino'];
        for ($numero = 1; $numero <= $ultimoTotal; $numero++) {
            Miembro::query()->firstOrCreate([
                'iglesia_id' => $iglesia->id,
                'nombres' => 'Registro de demostración',
                'apellidos' => sprintf('%s-%03d', $iglesia->codigo, $numero),
            ], [
                'categoria' => $categorias[($numero + $indice) % count($categorias)],
                'estado' => 'activo',
                'observaciones' => self::Fuente,
            ]);
        }
    }
}
