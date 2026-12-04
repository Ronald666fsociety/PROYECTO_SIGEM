<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveIglesiaRequest;
use App\Models\Circuito;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class IglesiaController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = Iglesia::with('circuito')->withCount('miembrosActivos');
        $buscar = $request->query('buscar');
        $buscar = is_string($buscar) ? Str::substr(trim($buscar), 0, 100) : '';
        $circuitoId = false;
        $circuitos = collect();

        if ($user->isLocal()) {
            $query->where('id', $user->iglesia_id);
        } elseif ($user->isCircuito()) {
            $query->where('circuito_id', $user->circuito_id);
        } else {
            $circuitos = Circuito::orderBy('nombre')->get();
            $circuitoId = filter_var($request->query('circuito_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($circuitoId !== false) {
                $query->where('circuito_id', $circuitoId);
            }
        }

        if ($buscar !== '') {
            $query->where(function ($query) use ($buscar): void {
                $query->whereLike('nombre', "%{$buscar}%")
                    ->orWhereLike('codigo', "%{$buscar}%")
                    ->orWhereLike('localidad', "%{$buscar}%");
            });
        }

        $iglesias = $query->orderBy('nombre')->orderBy('id')->paginate(24)->withQueryString();

        return view('iglesias.index', compact('iglesias', 'circuitos', 'buscar', 'circuitoId'));
    }

    public function create(): View
    {
        $circuitos = Circuito::where('estado', 'activo')->orderBy('nombre')->get();

        return view('iglesias.create', compact('circuitos'));
    }

    public function store(SaveIglesiaRequest $request): RedirectResponse
    {
        $iglesia = Iglesia::create($request->validated());

        return redirect()->route('iglesias.show', $iglesia)->with('success', 'La iglesia fue registrada correctamente.');
    }

    public function show(Iglesia $iglesia): View
    {
        $user = auth()->user();

        // Scope validation
        if ($user->isLocal() && (int) $iglesia->id !== (int) $user->iglesia_id) {
            abort(403, 'Acceso restringido: No tiene autorización para consultar los expedientes ni la gestión de otra iglesia.');
        }

        if ($user->isCircuito() && (int) $iglesia->circuito_id !== (int) $user->circuito_id) {
            abort(403, 'Acceso restringido: Esta iglesia no corresponde a su circuito asignado.');
        }

        $iglesia->load('circuito');
        $miembrosActivos = $iglesia->miembros()->where('estado', 'activo')->count();
        $miembrosPorCategoria = $iglesia->miembros()
            ->where('estado', 'activo')
            ->selectRaw('categoria, COUNT(*) as total')
            ->groupBy('categoria')
            ->get();

        $conteos = $iglesia->conteos()
            ->validadosDelEntorno()
            ->orderBy('anio', 'desc')
            ->orderBy('mes', 'desc')
            ->limit(12)
            ->get()
            ->reverse()
            ->values();

        return view('iglesias.show', compact('iglesia', 'miembrosActivos', 'miembrosPorCategoria', 'conteos'));
    }

    public function edit(Iglesia $iglesia): View
    {
        $circuitos = Circuito::where('estado', 'activo')->orderBy('nombre')->get();

        return view('iglesias.edit', compact('iglesia', 'circuitos'));
    }

    public function update(SaveIglesiaRequest $request, Iglesia $iglesia): RedirectResponse
    {
        DB::transaction(function () use ($request, $iglesia): void {
            $locked = Iglesia::query()->lockForUpdate()->findOrFail($iglesia->id);
            $locked->update($request->validated());

            foreach (User::query()->where('rol', 'local')->where('iglesia_id', $locked->id)->get() as $local) {
                $local->update(['circuito_id' => $locked->circuito_id]);
            }
        });

        return redirect()->route('iglesias.show', $iglesia)->with('success', 'La iglesia fue actualizada correctamente.');
    }

    public function destroy(Iglesia $iglesia): RedirectResponse
    {
        $iglesia->update(['estado' => 'inactivo']);

        return redirect()->route('iglesias.index')->with('success', 'La iglesia fue marcada como inactiva.');
    }
}
