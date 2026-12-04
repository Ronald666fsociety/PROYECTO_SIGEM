<?php

namespace App\Http\Controllers;

use App\Models\Iglesia;
use App\Models\Miembro;
use App\Models\User;
use App\Services\MembresiaExportacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MembresiaController extends Controller
{
    /**
     * Check if the authenticated user has permission to manage or view this member.
     */
    private function autorizarMiembro(Miembro $miembro): void
    {
        $user = auth()->user();

        if ($user->hasAccesoDistrito()) {
            return; // Admin and Distrito have universal access
        }

        if ($user->isLocal()) {
            if ((int) $miembro->iglesia_id !== (int) $user->iglesia_id) {
                abort(403, 'Acceso restringido: No tiene autorización para consultar o gestionar miembros pertenecientes a otra iglesia local.');
            }

            return;
        }

        if ($user->isCircuito()) {
            $circuitoId = $miembro->iglesia->circuito_id ?? null;
            if ((int) $circuitoId !== (int) $user->circuito_id) {
                abort(403, 'Acceso restringido: No tiene autorización para consultar o gestionar miembros pertenecientes a otro circuito.');
            }

            return;
        }

        abort(403, 'Acceso no autorizado.');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $filtros = $this->filtrosListado($request);
        $miembros = $this->consultaListado($user, $filtros)->paginate(20)->appends($filtros);
        $iglesias = $user->filtrarIglesias(Iglesia::query())
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get();
        $puedeRegistrar = $user->hasAccesoDistrito() || $user->isLocal();

        return view('membresia.index', compact('miembros', 'iglesias', 'filtros', 'puedeRegistrar'));
    }

    public function exportar(Request $request, string $formato, MembresiaExportacion $exportacion): Response
    {
        $user = $request->user();
        $filtros = $this->filtrosListado($request);
        $consulta = $this->consultaListado($user, $filtros);
        $filas = $exportacion->filas($consulta->lazy(500));
        $demostracion = (bool) config('sigem.demo_mode');
        $nombre = ($demostracion ? 'demostracion_' : '').'membresia-kollasuyo';
        $headers = ['Cache-Control' => 'private, no-store'];

        return match ($formato) {
            'xlsx' => response($exportacion->excel($filas, $demostracion), 200, $headers + [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$nombre.'.xlsx"',
            ]),
            'pdf' => response($exportacion->pdf($filas, $demostracion), 200, $headers + [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$nombre.'.pdf"',
            ]),
            'imprimir' => response()->view('membresia.imprimir', [
                'filas' => $filas,
                'columnas' => MembresiaExportacion::COLUMNAS,
                'demostracion' => $demostracion,
            ], 200, $headers),
        };
    }

    /** @return array{iglesia_id?: int|null, categoria?: string|null, estado?: string|null, buscar?: string|null} */
    private function filtrosListado(Request $request): array
    {
        $filtros = $request->validate([
            'iglesia_id' => ['nullable', 'integer', 'min:1'],
            'categoria' => ['nullable', 'in:miembro_pleno,miembro_preparatorio,simpatizante,nino'],
            'estado' => ['nullable', 'in:activo,inactivo,transferido,fallecido'],
            'buscar' => ['nullable', 'string', 'max:200'],
        ]);

        if ($request->user()->isLocal()) {
            unset($filtros['iglesia_id']);
        }

        return array_filter($filtros, static fn ($valor): bool => $valor !== null);
    }

    /**
     * @param  array{iglesia_id?: int, categoria?: string, estado?: string, buscar?: string}  $filtros
     * @return Builder<Miembro>
     */
    private function consultaListado(User $user, array $filtros): Builder
    {
        abort_unless(
            $user->hasAccesoDistrito() || ($user->isLocal() && $user->iglesia_id) || ($user->isCircuito() && $user->circuito_id),
            403,
        );

        $consulta = Miembro::query()->with('iglesia.circuito');
        if (! $user->hasAccesoDistrito()) {
            $consulta->whereHas('iglesia', fn (Builder $iglesia) => $user->filtrarIglesias($iglesia));
        }

        foreach (['iglesia_id', 'categoria', 'estado'] as $columna) {
            if (isset($filtros[$columna])) {
                $consulta->where($columna, $filtros[$columna]);
            }
        }

        if (isset($filtros['buscar'])) {
            $patron = '%'.$filtros['buscar'].'%';
            $consulta->where(fn (Builder $coincidencias) => $coincidencias
                ->where('nombres', 'like', $patron)
                ->orWhere('apellidos', 'like', $patron)
                ->orWhere('ci', 'like', $patron));
        }

        return $consulta->orderBy('apellidos')->orderBy('id');
    }

    public function create()
    {
        $user = auth()->user();
        abort_unless($user->hasAccesoDistrito() || $user->isLocal(), 403);

        if ($user->isLocal()) {
            $iglesias = Iglesia::where('id', $user->iglesia_id)->get();
        } elseif ($user->isCircuito()) {
            $iglesias = Iglesia::where('circuito_id', $user->circuito_id)->where('estado', 'activo')->orderBy('nombre')->get();
        } else {
            $iglesias = Iglesia::where('estado', 'activo')->orderBy('nombre')->get();
        }

        return view('membresia.create', compact('iglesias'));
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        abort_unless($user->hasAccesoDistrito() || $user->isLocal(), 403);

        $validated = $request->validate([
            'iglesia_id' => 'required|exists:iglesias,id',
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'ci' => 'nullable|string|max:20',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:masculino,femenino',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'categoria' => 'required|in:miembro_pleno,miembro_preparatorio,simpatizante,nino',
            'fecha_ingreso' => 'nullable|date',
            'direccion' => 'nullable|string|max:255',
            'observaciones' => 'nullable|string',
        ]);

        // Enforce role assignment boundaries
        if ($user->isLocal()) {
            $validated['iglesia_id'] = $user->iglesia_id;
        } elseif ($user->isCircuito()) {
            $iglesia = Iglesia::find($validated['iglesia_id']);
            if (! $iglesia || (int) $iglesia->circuito_id !== (int) $user->circuito_id) {
                abort(403, 'No puede registrar miembros en iglesias fuera de su circuito asignado.');
            }
        }

        $validated['estado'] = 'activo';
        $validated['fecha_ingreso'] = $validated['fecha_ingreso'] ?? now()->toDateString();
        // Se conserva el campo heredado mientras existan instalaciones anteriores de SIGEM.
        $validated['fecha_registro'] = $validated['fecha_ingreso'];
        DB::transaction(function () use ($user, $validated): void {
            $iglesia = Iglesia::query()->lockForUpdate()->findOrFail($validated['iglesia_id']);
            abort_unless($user->puedeRegistrarIglesia($iglesia), 403, 'El registro requiere una iglesia activa dentro de su ámbito.');

            Miembro::create($validated);
        }, 3);

        return redirect()->route('membresia.index')
            ->with('success', 'Miembro registrado exitosamente en la congregación.');
    }

    public function show(Miembro $miembro)
    {
        $this->autorizarMiembro($miembro);
        $miembro->load('iglesia.circuito');

        return view('membresia.show', compact('miembro'));
    }

    public function edit(Miembro $miembro)
    {
        $this->autorizarMiembro($miembro);
        $user = auth()->user();
        abort_unless($user->puedeRegistrarIglesia($miembro->iglesia), 403);

        if ($user->isLocal()) {
            $iglesias = Iglesia::where('id', $user->iglesia_id)->get();
        } elseif ($user->isCircuito()) {
            $iglesias = Iglesia::where('circuito_id', $user->circuito_id)->where('estado', 'activo')->get();
        } else {
            $iglesias = Iglesia::where('estado', 'activo')->orderBy('nombre')->get();
        }

        return view('membresia.edit', compact('miembro', 'iglesias'));
    }

    public function update(Request $request, Miembro $miembro)
    {
        $this->autorizarMiembro($miembro);
        $user = auth()->user();
        abort_unless($user->puedeRegistrarIglesia($miembro->iglesia), 403);

        $validated = $request->validate([
            'iglesia_id' => 'required|exists:iglesias,id',
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'ci' => 'nullable|string|max:20',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:masculino,femenino',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'categoria' => 'required|in:miembro_pleno,miembro_preparatorio,simpatizante,nino',
            'estado' => 'required|in:activo,inactivo,transferido',
            'fecha_ingreso' => 'nullable|date',
            'fecha_baja' => 'nullable|date',
            'motivo_baja' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'observaciones' => 'nullable|string',
        ]);

        if ($user->isLocal()) {
            $validated['iglesia_id'] = $user->iglesia_id; // Prevent church tampering
        } elseif ($user->isCircuito()) {
            $iglesia = Iglesia::find($validated['iglesia_id']);
            if (! $iglesia || (int) $iglesia->circuito_id !== (int) $user->circuito_id) {
                abort(403, 'No puede reasignar miembros a iglesias fuera de su circuito asignado.');
            }
        }

        if (! empty($validated['fecha_ingreso'])) {
            $validated['fecha_registro'] = $validated['fecha_ingreso'];
        }

        DB::transaction(function () use ($miembro, $user, $validated): void {
            $iglesiaDestino = Iglesia::query()->lockForUpdate()->findOrFail($validated['iglesia_id']);
            abort_unless($user->puedeRegistrarIglesia($iglesiaDestino), 403, 'La iglesia de destino debe estar activa y dentro de su ámbito.');

            $miembro->update($validated);
        }, 3);

        return redirect()->route('membresia.index')
            ->with('success', 'Datos del miembro actualizados exitosamente.');
    }

    public function destroy(Miembro $miembro)
    {
        $this->autorizarMiembro($miembro);
        $user = auth()->user();
        abort_unless($user->puedeRegistrarIglesia($miembro->iglesia), 403);

        // La baja es administrativa: se conserva el historial institucional y su trazabilidad.
        $miembro->update([
            'estado' => 'inactivo',
            'fecha_baja' => now()->toDateString(),
            'motivo_baja' => 'Baja registrada por '.$user->rol_display.' ('.$user->name.')',
        ]);

        return redirect()->route('membresia.index')
            ->with('success', 'El miembro ha sido dado de baja; su historial se conserva.');
    }
}
