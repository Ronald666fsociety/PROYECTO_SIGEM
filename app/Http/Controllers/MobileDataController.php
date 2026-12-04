<?php

namespace App\Http\Controllers;

use App\Models\AsistenciaMensual;
use App\Models\Comunicacion;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileDataController extends Controller
{
    public function iglesias(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->filtrarIglesias(Iglesia::query())
            ->where('estado', 'activo')->orderBy('nombre')->get(['id', 'nombre', 'circuito_id'])]);
    }

    public function resumen(Request $request): JsonResponse
    {
        $query = ConteoMembresia::query()->whereHas('iglesia', fn (Builder $q) => $request->user()->filtrarIglesias($q)->where('estado', 'activo'))
            ->validadosDelEntorno();
        $last = (clone $query)->orderByDesc('anio')->orderByDesc('mes')->first();
        $cut = $last ? (clone $query)->where('anio', $last->anio)->where('mes', $last->mes) : null;

        return response()->json(['data' => [
            'periodo' => $last?->periodo,
            'miembros_registrados' => $cut ? (int) (clone $cut)->sum('total_activos') : null,
            'iglesias_con_corte' => $cut ? (clone $cut)->distinct()->count('iglesia_id') : 0,
            'iglesias_del_ambito' => $request->user()->filtrarIglesias(Iglesia::query())->where('estado', 'activo')->count(),
            'demostracion' => (bool) config('sigem.demo_mode'),
            'criterio' => config('sigem.demo_mode')
                ? 'Demostración con cortes simulados de las iglesias activas del ámbito autorizado.'
                : 'Resumen de las iglesias activas del ámbito autorizado, con cortes reales validados. Un periodo sin registros se presenta sin dato.',
        ]]);
    }

    public function conteos(Request $request): JsonResponse
    {
        $query = ConteoMembresia::query()->whereHas('iglesia', fn (Builder $q) => $request->user()->filtrarIglesias($q));

        return response()->json($query->orderByDesc('anio')->orderByDesc('mes')->orderBy('id')->paginate(24, [
            'id', 'iglesia_id', 'anio', 'mes', 'total_activos', 'estado', 'es_sintetico', 'fuente_datos', 'version_datos',
        ]));
    }

    public function asistencias(Request $request): JsonResponse
    {
        return response()->json(AsistenciaMensual::query()
            ->whereHas('iglesia', fn (Builder $q) => $request->user()->filtrarIglesias($q))
            ->orderByDesc('anio')->orderByDesc('mes')->orderBy('id')->paginate(24, [
                'id', 'iglesia_id', 'anio', 'mes', 'total_asistencias', 'numero_reuniones', 'fuente_datos', 'es_sintetico',
            ]));
    }

    public function circulares(Request $request): JsonResponse
    {
        return response()->json(Comunicacion::query()->visiblesPara($request->user())
            ->orderByDesc('fecha_envio')->orderByDesc('id')->paginate(24, [
                'id', 'titulo', 'prioridad', 'fecha_envio', 'imagen_evidencia',
            ])->through(fn (Comunicacion $circular): array => [
                ...$circular->toArray(),
                'imagen_url' => $circular->imagenUrlApi(),
            ]));
    }

    public function circular(Request $request, Comunicacion $comunicacion): JsonResponse
    {
        $this->authorizeCircular($request, $comunicacion);
        $comunicacion->loadMissing('remitente:id,name');

        return response()->json([
            'data' => [
                ...$comunicacion->only(['id', 'titulo', 'contenido', 'prioridad', 'fecha_envio', 'imagen_evidencia', 'tiene_imagen']),
                'imagen_url' => $comunicacion->imagenUrlApi(),
                'remitente_nombre' => $comunicacion->remitente?->name,
            ],
        ]);
    }

    public function lectura(Request $request, Comunicacion $comunicacion): JsonResponse
    {
        $this->authorizeCircular($request, $comunicacion);
        $comunicacion->registrarLectura($request->user());

        return response()->json(['message' => 'Lectura registrada.']);
    }

    private function authorizeCircular(Request $request, Comunicacion $comunicacion): void
    {
        abort_unless(Comunicacion::query()->visiblesPara($request->user())->whereKey($comunicacion->id)->exists(), 403);
    }
}
