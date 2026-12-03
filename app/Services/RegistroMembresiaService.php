<?php

namespace App\Services;

use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistroMembresiaService
{
    /** @param array<string, mixed> $data */
    public function guardar(User $user, array $data): ConteoMembresia
    {
        $iglesia = Iglesia::findOrFail($data['iglesia_id']);
        abort_unless($user->puedeRegistrarIglesia($iglesia), 403, 'Solo puede registrar datos de su iglesia autorizada.');

        return DB::transaction(function () use ($user, $data, $iglesia): ConteoMembresia {
            $conteo = ConteoMembresia::query()
                ->where('iglesia_id', $iglesia->id)
                ->where('anio', $data['anio'])
                ->where('mes', $data['mes'])
                ->lockForUpdate()
                ->first();
            if ($conteo && $conteo->estado !== 'borrador') {
                throw ValidationException::withMessages(['mes' => 'Este corte ya está validado o cerrado y no puede sobrescribirse.']);
            }
            $previous = $conteo?->getAttributes();
            $sintetico = (bool) ($data['es_sintetico'] ?? $conteo?->es_sintetico ?? true);
            $fuente = $sintetico
                ? 'prueba_funcional_manual'
                : ($data['fuente_datos'] ?? ($conteo?->es_sintetico === false ? $conteo->fuente_datos : null));
            if (blank($fuente)) {
                throw ValidationException::withMessages(['fuente_datos' => 'Indique la fuente del conteo institucional.']);
            }

            $fecha = Carbon::create($data['anio'], $data['mes'], 1)->endOfMonth();
            $conteo ??= new ConteoMembresia;
            $conteo->fill([
                'iglesia_id' => $iglesia->id,
                'anio' => $data['anio'],
                'mes' => $data['mes'],
                'total_activos' => $data['total_activos'],
                'total_inactivos' => $data['total_inactivos'] ?? $conteo->total_inactivos ?? 0,
                'total_nuevos' => $data['total_nuevos'] ?? $conteo->total_nuevos ?? 0,
                'total_transferidos' => $data['total_transferidos'] ?? $conteo->total_transferidos ?? 0,
                'total_bajas' => $data['total_bajas'] ?? $conteo->total_bajas ?? 0,
                'fecha_corte' => $data['fecha_corte'] ?? $conteo->fecha_corte ?? ($fecha->isFuture() ? now()->toDateString() : $fecha->toDateString()),
                'estado' => 'borrador',
                'es_sintetico' => $sintetico,
                'fuente_datos' => $fuente,
                'version_datos' => $data['version_datos'] ?? $conteo->version_datos ?? 'registro_operativo',
                'archivo_origen' => null,
                'hash_archivo' => null,
                'observaciones_calidad' => $data['observaciones_calidad'] ?? $conteo->observaciones_calidad ?? 'Pendiente de validación institucional.',
                'registrado_por' => $user->id,
                'validado_por' => null,
                'fecha_validacion' => null,
                'observacion_validacion' => null,
            ]);
            $conteo->save();
            $this->registrarRevision($conteo, $previous, $user, $previous ? 'Actualización de borrador' : 'Registro inicial');

            return $conteo;
        });
    }

    public function validar(User $user, ConteoMembresia $conteo, string $estado, ?string $observacion): ConteoMembresia
    {
        abort_unless($user->puedeValidarConteos(), 403);

        return DB::transaction(function () use ($user, $conteo, $estado, $observacion): ConteoMembresia {
            $locked = ConteoMembresia::query()->lockForUpdate()->findOrFail($conteo->id);
            if ($estado !== 'validado' || $locked->estado !== 'borrador') {
                throw ValidationException::withMessages(['estado' => 'Solo se pueden validar cortes en estado borrador.']);
            }
            $previous = $locked->getAttributes();
            $locked->update([
                'estado' => $estado,
                'validado_por' => $user->id,
                'fecha_validacion' => now(),
                'observacion_validacion' => $observacion,
            ]);
            $this->registrarRevision($locked, $previous, $user, $observacion ?? 'Validación institucional');

            return $locked;
        });
    }

    /** @param array<string, mixed>|null $previous */
    public function registrarRevision(ConteoMembresia $conteo, ?array $previous, User $user, string $motivo): void
    {
        DB::table('conteos_membresia_revisiones')->insert([
            'conteo_membresia_id' => $conteo->id,
            'datos_anteriores' => $previous === null ? null : json_encode($previous, JSON_THROW_ON_ERROR),
            'datos_nuevos' => json_encode($conteo->getAttributes(), JSON_THROW_ON_ERROR),
            'motivo' => $motivo,
            'realizado_por' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
