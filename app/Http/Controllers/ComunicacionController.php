<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreComunicacionRequest;
use App\Models\Circuito;
use App\Models\Comunicacion;
use App\Models\Iglesia;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComunicacionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $recibidas = Comunicacion::query()->visiblesPara($user)
            ->with(['remitente', 'iglesia', 'circuito'])
            ->withExists(['destinatarios as leida_por_usuario' => fn (Builder $query) => $query
                ->where('destinatario_id', $user->id)
                ->where('leido', true)])
            ->latest('fecha_envio')
            ->paginate(10, ['*'], 'recibidas');

        $enviadas = Comunicacion::query()
            ->where('tipo', 'circular')
            ->with(['iglesia', 'circuito'])
            ->withCount('destinatarios')
            ->where('remitente_id', $user->id)
            ->latest('fecha_envio')
            ->paginate(10, ['*'], 'enviadas');

        return view('comunicaciones.index', compact('recibidas', 'enviadas'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->puedePublicarCirculares(), 403);
        [$iglesias, $circuitos] = $this->catalogosPermitidos($request->user());

        return view('comunicaciones.create', compact('iglesias', 'circuitos'));
    }

    public function store(StoreComunicacionRequest $request): RedirectResponse
    {
        $data = $this->normalizeScope($request->validated(), $request->user());
        $destinatarios = $this->destinatarios($data, $request->user());

        if ($destinatarios->isEmpty()) {
            throw ValidationException::withMessages([
                'nivel' => 'No existen otros usuarios activos en el destino seleccionado.',
            ]);
        }

        if ($request->hasFile('imagen_evidencia')) {
            $data['imagen_evidencia'] = $this->guardarImagen($request->file('imagen_evidencia'));
        }

        $comunicacion = DB::transaction(function () use ($data, $destinatarios, $request) {
            $comunicacion = Comunicacion::create([
                ...$data,
                'remitente_id' => $request->user()->id,
                'estado' => 'enviada',
                'fecha_envio' => now(),
            ]);

            $comunicacion->destinatarios()->createMany(
                $destinatarios->map(fn (int $id) => ['destinatario_id' => $id])->all()
            );

            return $comunicacion;
        });

        return redirect()
            ->route('comunicaciones.show', $comunicacion)
            ->with('success', 'La comunicación interna fue enviada correctamente.');
    }

    public function archivo(Request $request, Comunicacion $comunicacion): StreamedResponse
    {
        abort_unless(Comunicacion::query()->visiblesPara($request->user())->whereKey($comunicacion->id)->exists(), 403);
        abort_unless($comunicacion->tiene_imagen, 404);

        $path = 'circulares/'.basename($comunicacion->imagen_evidencia);
        $disk = Storage::disk('local')->exists($path) ? Storage::disk('local') : Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function subirEvidencia(Request $request, Comunicacion $comunicacion): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()?->puedePublicarCirculares(), 403);
        abort_unless(Comunicacion::query()->visiblesPara($request->user())->whereKey($comunicacion->id)->exists(), 403);
        $request->validate([
            'imagen_evidencia' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'imagen_evidencia.required' => 'Seleccione la imagen de la nota firmada.',
            'imagen_evidencia.image' => 'El archivo adjunto debe ser una imagen válida de la nota firmada.',
            'imagen_evidencia.mimes' => 'La evidencia debe estar en formato JPG, JPEG, PNG o WEBP.',
            'imagen_evidencia.max' => 'La imagen de la nota firmada no debe superar los 5 MB.',
        ]);

        $path = $this->guardarImagen($request->file('imagen_evidencia'));
        $anterior = DB::transaction(function () use ($comunicacion, $path): ?string {
            $actual = Comunicacion::query()->lockForUpdate()->findOrFail($comunicacion->id);
            $anterior = $actual->imagen_evidencia;
            $actual->update(['imagen_evidencia' => $path]);

            return $anterior;
        });
        if ($anterior !== null) {
            Storage::disk('local')->delete($anterior);
        }
        $comunicacion->refresh();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Evidencia de nota firmada adjuntada correctamente.',
                'data' => [
                    'id' => $comunicacion->id,
                    'imagen_evidencia' => $comunicacion->imagen_evidencia,
                    'tiene_imagen' => $comunicacion->tiene_imagen,
                    'imagen_url' => $comunicacion->imagenUrlApi(),
                ],
            ]);
        }

        return redirect()
            ->route('comunicaciones.show', $comunicacion)
            ->with('success', 'La imagen de la nota con firmas fue adjuntada como evidencia.');
    }

    private function guardarImagen(UploadedFile $imagen): string
    {
        $path = $imagen->store('circulares', 'local');
        abort_if($path === false, 500, 'No se pudo guardar la evidencia de la circular.');

        return $path;
    }

    public function show(Request $request, Comunicacion $comunicacion): View
    {
        $user = $request->user();
        abort_unless(Comunicacion::query()->visiblesPara($user)->whereKey($comunicacion->id)->exists(), 403);
        $comunicacion->registrarLectura($user);

        $comunicacion->load(['remitente', 'iglesia', 'circuito', 'destinatarios.destinatario']);

        return view('comunicaciones.show', compact('comunicacion'));
    }

    /** @return array{0: \Illuminate\Database\Eloquent\Collection<int, Iglesia>, 1: \Illuminate\Database\Eloquent\Collection<int, Circuito>} */
    private function catalogosPermitidos(User $user): array
    {
        $iglesias = Iglesia::query()
            ->when($user->isLocal(), fn (Builder $query) => $query->whereKey($user->iglesia_id))
            ->when($user->isCircuito(), fn (Builder $query) => $query->where('circuito_id', $user->circuito_id))
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get();

        $circuitos = Circuito::query()
            ->when(! $user->hasAccesoDistrito(), fn (Builder $query) => $query->whereKey($user->circuito_id))
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get();

        return [$iglesias, $circuitos];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function normalizeScope(array $data, User $user): array
    {
        if ($user->isLocal()) {
            $data['nivel'] = 'iglesia';
            $data['iglesia_id'] = $user->iglesia_id;
            $data['circuito_id'] = $user->circuito_id;

            return $data;
        }

        if ($user->isCircuito()) {
            abort_if($data['nivel'] === 'distrito', 403);
            $data['circuito_id'] = $user->circuito_id;
            if ($data['nivel'] === 'iglesia') {
                $iglesia = Iglesia::findOrFail($data['iglesia_id']);
                abort_unless($user->puedeGestionarIglesia($iglesia), 403);
            } else {
                $data['iglesia_id'] = null;
            }

            return $data;
        }

        if ($data['nivel'] === 'iglesia') {
            $iglesia = Iglesia::findOrFail($data['iglesia_id']);
            $data['circuito_id'] = $iglesia->circuito_id;
        } elseif ($data['nivel'] === 'circuito') {
            $data['iglesia_id'] = null;
        } else {
            $data['iglesia_id'] = null;
            $data['circuito_id'] = null;
        }

        return $data;
    }

    /** @param array<string, mixed> $data @return \Illuminate\Support\Collection<int, int> */
    private function destinatarios(array $data, User $remitente): Collection
    {
        $query = User::query()->where('estado', 'activo')->whereKeyNot($remitente->id);

        if ($data['nivel'] === 'iglesia') {
            $query->where('iglesia_id', $data['iglesia_id']);
        } elseif ($data['nivel'] === 'circuito') {
            $query->where(function (Builder $scope) use ($data) {
                $scope->where('circuito_id', $data['circuito_id'])
                    ->orWhereHas('iglesia', fn (Builder $churches) => $churches->where('circuito_id', $data['circuito_id']));
            });
        }

        return $query->pluck('id');
    }
}
