<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAsistenciaRequest;
use App\Models\AsistenciaMensual;
use App\Models\Iglesia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AsistenciaController extends Controller
{
    public function index(Request $request): View
    {
        $asistencias = AsistenciaMensual::query()->visiblesPara($request->user())
            ->with(['iglesia.circuito', 'registrador'])
            ->orderByDesc('anio')->orderByDesc('mes')->orderBy('iglesia_id')->paginate(24);

        return view('asistencias.index', compact('asistencias'));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasAccesoDistrito() || $user->isLocal(), 403);
        $iglesias = Iglesia::query()->where('estado', 'activo')
            ->when($user->isLocal(), fn (Builder $query) => $query->whereKey($user->iglesia_id))
            ->orderBy('nombre')->get();

        return view('asistencias.create', compact('iglesias'));
    }

    public function store(StoreAsistenciaRequest $request): JsonResponse|RedirectResponse
    {
        $data = $request->validated();
        $iglesia = Iglesia::findOrFail($data['iglesia_id']);
        abort_unless($request->user()->puedeRegistrarIglesia($iglesia), 403);
        if (AsistenciaMensual::where('iglesia_id', $iglesia->id)->where('anio', $data['anio'])->where('mes', $data['mes'])->exists()) {
            throw ValidationException::withMessages(['mes' => 'Ya existe un registro de asistencia para esta iglesia y mes. Se conserva el registro anterior.']);
        }
        $sintetico = (bool) ($data['es_sintetico'] ?? true);
        $asistencia = AsistenciaMensual::create([
            'iglesia_id' => $iglesia->id,
            'anio' => $data['anio'],
            'mes' => $data['mes'],
            'total_asistencias' => $data['total_asistencias'],
            'numero_reuniones' => $data['numero_reuniones'],
            'es_sintetico' => $sintetico,
            'fuente_datos' => $sintetico ? 'prueba_funcional_manual' : $data['fuente_datos'],
            'registrado_por' => $request->user()->id,
            'fecha_registro' => now()->toDateString(),
        ]);
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Asistencia mensual registrada; no se utiliza como membresía en Holt.', 'data' => $asistencia], 201);
        }

        return redirect()->route('asistencias.index')->with('success', 'Asistencia registrada por separado; no alimenta el modelo de membresía.');
    }
}
