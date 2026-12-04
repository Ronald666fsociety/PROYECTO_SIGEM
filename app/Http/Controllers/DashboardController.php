<?php

namespace App\Http\Controllers;

use App\Models\AsistenciaMensual;
use App\Models\Comunicacion;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\Prediccion;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $iglesias = $user->filtrarIglesias(Iglesia::query())->where('estado', 'activo')->get();
        $query = ConteoMembresia::query()->visiblesPara($user)->validadosDelEntorno()->whereIn('iglesia_id', $iglesias->pluck('id'));
        $ultimoConteo = (clone $query)->orderByDesc('anio')->orderByDesc('mes')->first();
        $corte = $ultimoConteo ? (clone $query)->where('anio', $ultimoConteo->anio)->where('mes', $ultimoConteo->mes)->get() : collect();
        $totalActual = $corte->isEmpty() ? null : $corte->sum('total_activos');
        $serie = (clone $query)->selectRaw('anio, mes, SUM(total_activos) as total_activos, COUNT(DISTINCT iglesia_id) as cobertura')
            ->groupBy('anio', 'mes')->orderByDesc('anio')->orderByDesc('mes')->limit(12)->get()->reverse()->values();
        $borradores = ConteoMembresia::visiblesPara($user)->where('estado', 'borrador')->count();
        $pruebas = ConteoMembresia::visiblesPara($user)->where('es_sintetico', true)->count();
        $circulares = Comunicacion::visiblesPara($user)->latest('fecha_envio')->limit(5)->get();
        $asistencias = AsistenciaMensual::visiblesPara($user)->count();
        $prediccion = $user->hasAccesoDistrito() ? Prediccion::latest('fecha_ejecucion')->first() : null;

        return view('dashboard', compact('iglesias', 'ultimoConteo', 'corte', 'totalActual', 'serie', 'borradores', 'pruebas', 'circulares', 'asistencias', 'prediccion'));
    }
}
