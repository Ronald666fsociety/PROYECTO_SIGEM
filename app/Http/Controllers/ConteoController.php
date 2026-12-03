<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreConteoRequest;
use App\Models\ConteoMembresia;
use App\Models\Iglesia;
use App\Models\User;
use App\Services\RegistroMembresiaService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConteoController extends Controller
{
    private const IGLESIAS_DISTRITALES_ESPERADAS = 24;

    private function obtenerResumenCompuerta(User $user): array
    {
        $cortes = ConteoMembresia::query()
            ->visiblesPara($user)
            ->where('estado', 'validado')
            ->select(
                'anio',
                'mes',
                DB::raw('GROUP_CONCAT(iglesia_id) as iglesias_incluidas'),
                DB::raw('MAX(CASE WHEN es_sintetico = 1 THEN 1 ELSE 0 END) as contiene_sinteticos'),
            )
            ->groupBy('anio', 'mes')
            ->orderBy('anio')
            ->orderBy('mes')
            ->get();

        $indices = $cortes
            ->map(fn ($corte): int => ((int) $corte->anio * 12) + (int) $corte->mes - 1)
            ->values();
        $serieContinua = $indices->count() > 0;
        for ($indice = 1; $indice < $indices->count(); $indice++) {
            if ($indices[$indice] - $indices[$indice - 1] !== 1) {
                $serieContinua = false;
                break;
            }
        }

        $iglesiasPorMes = $cortes->map(function (ConteoMembresia $corte): array {
            $iglesias = array_map('intval', explode(',', $corte->iglesias_incluidas));
            sort($iglesias, SORT_NUMERIC);

            return $iglesias;
        });
        $esDistrital = $user->hasAccesoDistrito();
        $iglesiasReferencia = $esDistrital
            ? ($iglesiasPorMes->first() ?? [])
            : $this->iglesiasPermitidas($user)->modelKeys();
        sort($iglesiasReferencia, SORT_NUMERIC);

        $iglesiasEsperadas = $esDistrital ? self::IGLESIAS_DISTRITALES_ESPERADAS : count($iglesiasReferencia);
        $coberturaCompleta = $iglesiasEsperadas > 0 && $iglesiasPorMes->isNotEmpty()
            && count(array_unique($iglesiasReferencia)) === $iglesiasEsperadas
            && count($iglesiasReferencia) === $iglesiasEsperadas
            && $iglesiasPorMes->every(fn (array $iglesias): bool => $iglesias === $iglesiasReferencia);
        $contieneSinteticos = $cortes->contains(
            fn ($corte): bool => (bool) $corte->contiene_sinteticos
        );
        $aprobadaEstructural = $cortes->count() >= 20 && $serieContinua && $coberturaCompleta;
        $primerCorte = $cortes->first();
        $ultimoCorte = $cortes->last();

        return [
            'total_meses' => $cortes->count(),
            'requerido' => 20,
            'serie_continua' => $serieContinua,
            'cobertura_completa' => $coberturaCompleta,
            'contiene_sinteticos' => $contieneSinteticos,
            'aprobada' => $aprobadaEstructural,
            'aprobada_validacion_real' => $aprobadaEstructural && ! $contieneSinteticos,
            'primer_periodo' => $primerCorte ? "{$primerCorte->mes}/{$primerCorte->anio}" : '--',
            'ultimo_periodo' => $ultimoCorte ? "{$ultimoCorte->mes}/{$ultimoCorte->anio}" : '--',
            'total_registros' => ConteoMembresia::visiblesPara($user)->count(),
            'iglesias_esperadas' => $iglesiasEsperadas,
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = ConteoMembresia::with(['iglesia.circuito', 'registrador', 'validador'])->visiblesPara($user);

        // Scope by user role
        if ($user->isLocal()) {
            $query->where('iglesia_id', $user->iglesia_id);
        } elseif ($user->isCircuito()) {
            $query->whereHas('iglesia', function ($q) use ($user) {
                $q->where('circuito_id', $user->circuito_id);
            });
        }

        // Filters
        if ($request->filled('anio')) {
            $query->where('anio', $request->anio);
        }
        if ($request->filled('mes')) {
            $query->where('mes', $request->mes);
        }
        if ($request->filled('iglesia_id') && ! $user->isLocal()) {
            $query->where('iglesia_id', $request->iglesia_id);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $conteos = $query->orderBy('anio', 'desc')
            ->orderBy('mes', 'desc')
            ->orderBy('iglesia_id', 'asc')
            ->paginate(24);

        $anios = ConteoMembresia::visiblesPara($user)->select('anio')->distinct()->orderBy('anio', 'desc')->pluck('anio');
        $iglesias = $this->iglesiasPermitidas($user);

        $resumenCompuerta = $this->obtenerResumenCompuerta($user);
        $totalMesesDistritales = $resumenCompuerta['total_meses'];
        $compuertaAprobada = $resumenCompuerta['aprobada_validacion_real'];

        return view('conteos.index', compact('conteos', 'anios', 'iglesias', 'totalMesesDistritales', 'compuertaAprobada', 'resumenCompuerta'));
    }

    public function create()
    {
        $user = auth()->user();
        abort_unless($user->hasAccesoDistrito() || $user->isLocal(), 403);
        $iglesias = $this->iglesiasPermitidas($user);

        $anioActual = (int) date('Y');
        $mesActual = (int) date('n');

        return view('conteos.create', compact('iglesias', 'anioActual', 'mesActual'));
    }

    public function store(StoreConteoRequest $request, RegistroMembresiaService $registros): JsonResponse|RedirectResponse
    {
        $conteo = $registros->guardar($request->user(), $request->validated());
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Corte guardado como borrador, pendiente de validación institucional.', 'data' => $conteo], $conteo->wasRecentlyCreated ? 201 : 200);
        }

        return redirect()->route('conteos.index')->with('success', 'Corte guardado como borrador; requiere validación institucional.');
    }

    public function revisiones(Request $request, ConteoMembresia $conteo): View
    {
        abort_unless(ConteoMembresia::visiblesPara($request->user())->whereKey($conteo->id)->exists(), 404);

        $conteo->load('iglesia');
        $revisiones = DB::table('conteos_membresia_revisiones as revision')
            ->leftJoin('users as responsable', 'responsable.id', '=', 'revision.realizado_por')
            ->where('revision.conteo_membresia_id', $conteo->id)
            ->orderByDesc('revision.id')
            ->paginate(15, [
                'revision.datos_anteriores', 'revision.datos_nuevos', 'revision.motivo',
                'revision.created_at', 'responsable.name as responsable',
            ])->through(fn (object $revision): array => [
                'fecha' => $revision->created_at,
                'responsable' => $revision->responsable,
                'motivo' => $revision->motivo,
                'anterior' => json_decode($revision->datos_anteriores ?? 'null', true),
                'nuevo' => json_decode($revision->datos_nuevos, true),
            ]);

        return view('conteos.revisiones', compact('conteo', 'revisiones'));
    }

    public function validar(Request $request, ConteoMembresia $conteo, RegistroMembresiaService $registros): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->puedeValidarConteos(), 403);
        $data = $request->validate([
            'estado' => ['required', 'in:validado'],
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);
        $conteo = $registros->validar($request->user(), $conteo, $data['estado'], $data['observacion'] ?? null);
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Estado del corte actualizado.', 'data' => $conteo]);
        }

        return redirect()->route('conteos.index')->with('success', 'Validación registrada con responsable y fecha.');
    }

    public function importar()
    {
        $compuerta = $this->obtenerResumenCompuerta(auth()->user());

        return view('conteos.importar', compact('compuerta'));
    }

    public function descargarPlantilla(): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_conteos_historicos_sigem.csv"',
        ];

        $iglesias = Iglesia::with('circuito')->where('estado', 'activo')->orderBy('id')->get();

        return response()->stream(function () use ($iglesias) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM for Microsoft Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // CSV Header
            fputcsv($handle, [
                'codigo_iglesia',
                'nombre_iglesia',
                'circuito',
                'anio',
                'mes',
                'total_activos',
                'total_inactivos',
                'total_nuevos',
                'total_transferidos',
                'total_bajas',
                'fecha_corte',
                'estado',
            ]);

            // Sample rows: 36 months structure guide for each church or recent years
            $aniosEjemplo = [2023, 2024, 2025];
            foreach ($iglesias as $ig) {
                foreach ($aniosEjemplo as $anio) {
                    for ($mes = 1; $mes <= 12; $mes++) {
                        $fechaCorte = date('Y-m-t', strtotime("{$anio}-{$mes}-01"));
                        fputcsv($handle, [
                            $ig->codigo,
                            $ig->nombre,
                            $ig->circuito->nombre ?? 'Distrito',
                            $anio,
                            $mes,
                            '',
                            '',
                            '',
                            '',
                            '',
                            $fechaCorte,
                            '',
                        ]);
                    }
                }
            }

            fclose($handle);
        }, 200, $headers);
    }

    public function procesarImportacion(Request $request, RegistroMembresiaService $registros)
    {
        abort_unless($request->user()->puedeValidarConteos(), 403);
        $validated = $request->validate([
            'archivo_csv' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'fuente_datos' => ['required', 'string', 'max:150'],
            'version_datos' => ['required', 'string', 'max:80'],
            'confirmacion_origen' => ['required', 'accepted'],
            'observaciones_calidad' => ['nullable', 'string', 'max:500'],
            'reemplazar_existentes' => ['nullable', 'boolean'],
            'reemplazar_sinteticos' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('archivo_csv');
        $reemplazar = $request->boolean('reemplazar_existentes');
        $reemplazarSinteticos = $request->boolean('reemplazar_sinteticos');
        $iglesiasMap = Iglesia::pluck('id', 'codigo')->toArray();
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return back()->withInput()->with('error', 'No se pudo abrir el archivo CSV subido.');
        }

        try {
            $bom = fread($handle, 3);
            if ($bom !== chr(0xEF).chr(0xBB).chr(0xBF)) {
                rewind($handle);
            }

            $header = fgetcsv($handle, 2000, ',');
            if (! $header) {
                return back()->withInput()->with('error', 'El archivo CSV está vacío o tiene un formato inválido.');
            }

            $header = array_map(
                fn ($column): string => Str::of((string) $column)->ascii()->lower()->trim()->replace(' ', '_')->toString(),
                $header,
            );
            $requiredColumns = ['codigo_iglesia', 'anio', 'mes', 'total_activos', 'estado'];
            $missingColumns = array_diff($requiredColumns, $header);
            if ($missingColumns !== []) {
                return back()->withInput()->with(
                    'error',
                    'Faltan columnas obligatorias: '.implode(', ', $missingColumns).'.',
                );
            }

            $rows = [];
            $errors = [];
            $seenPeriods = [];
            $line = 1;

            while (($data = fgetcsv($handle, 2000, ',')) !== false) {
                $line++;
                if (count($data) !== count($header)) {
                    $errors[] = "Línea {$line}: cantidad de columnas distinta de la cabecera.";

                    continue;
                }

                $row = array_combine($header, $data);
                $code = trim((string) ($row['codigo_iglesia'] ?? ''));
                $churchId = $iglesiasMap[$code] ?? null;
                $year = $this->parseNonNegativeInteger($row['anio'] ?? null);
                $month = $this->parseNonNegativeInteger($row['mes'] ?? null);
                $active = $this->parseNonNegativeInteger($row['total_activos'] ?? null);
                $inactive = $this->parseNonNegativeInteger($row['total_inactivos'] ?? 0);
                $newMembers = $this->parseNonNegativeInteger($row['total_nuevos'] ?? 0);
                $transferred = $this->parseNonNegativeInteger($row['total_transferidos'] ?? 0);
                $withdrawals = $this->parseNonNegativeInteger($row['total_bajas'] ?? 0);
                $state = Str::lower(trim((string) ($row['estado'] ?? '')));

                if (! $churchId) {
                    $errors[] = "Línea {$line}: código de iglesia no reconocido ({$code}).";
                }
                if ($year === null || $year < 2000 || $year > 2050) {
                    $errors[] = "Línea {$line}: año inválido.";
                }
                if ($month === null || $month < 1 || $month > 12) {
                    $errors[] = "Línea {$line}: mes inválido.";
                }
                if (in_array(null, [$active, $inactive, $newMembers, $transferred, $withdrawals], true)) {
                    $errors[] = "Línea {$line}: los conteos deben ser números enteros no negativos.";
                }
                if (! in_array($state, ['validado', 'cerrado'], true)) {
                    $errors[] = "Línea {$line}: los históricos deben estar validados o cerrados.";
                }

                if (! $churchId || $year === null || $month === null || $active === null
                    || $inactive === null || $newMembers === null || $transferred === null
                    || $withdrawals === null || ! in_array($state, ['validado', 'cerrado'], true)) {
                    continue;
                }

                $periodKey = "{$churchId}-{$year}-{$month}";
                if (isset($seenPeriods[$periodKey])) {
                    $errors[] = "Línea {$line}: registro duplicado para la misma iglesia y mes.";

                    continue;
                }
                $seenPeriods[$periodKey] = true;

                $cutDate = trim((string) ($row['fecha_corte'] ?? ''));
                if ($cutDate === '') {
                    $cutDate = date('Y-m-t', strtotime("{$year}-{$month}-01"));
                }
                $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $cutDate);
                if (! $parsedDate || $parsedDate->format('Y-m-d') !== $cutDate) {
                    $errors[] = "Línea {$line}: fecha de corte inválida; utilice AAAA-MM-DD.";

                    continue;
                }
                if ($parsedDate->format('Y-n') !== "{$year}-{$month}" || $parsedDate > new \DateTimeImmutable('today')) {
                    $errors[] = "Línea {$line}: el corte debe corresponder al año y mes informados y no puede ser futuro.";

                    continue;
                }

                $rows[] = [
                    'iglesia_id' => $churchId,
                    'anio' => $year,
                    'mes' => $month,
                    'total_activos' => $active,
                    'total_inactivos' => $inactive,
                    'total_nuevos' => $newMembers,
                    'total_transferidos' => $transferred,
                    'total_bajas' => $withdrawals,
                    'fecha_corte' => $cutDate,
                    'estado' => 'validado',
                ];
            }
        } finally {
            fclose($handle);
        }

        if ($errors !== []) {
            $detail = implode(' ', array_slice($errors, 0, 8));
            $remaining = count($errors) - min(count($errors), 8);
            if ($remaining > 0) {
                $detail .= " Existen {$remaining} errores adicionales.";
            }

            return back()->withInput()->with(
                'error',
                'Importación cancelada sin modificar la base de datos. '.$detail,
            );
        }

        if ($rows === []) {
            return back()->withInput()->with('error', 'El archivo no contiene registros válidos para importar.');
        }

        $userId = auth()->id();
        $sourceFile = basename($file->getClientOriginalName());
        $fileHash = hash_file('sha256', $file->getRealPath());

        DB::transaction(function () use ($reemplazar, $reemplazarSinteticos, $rows, $validated, $sourceFile, $fileHash, $userId, $registros, $request): void {
            foreach ($rows as $row) {
                $conteo = ConteoMembresia::query()
                    ->where('iglesia_id', $row['iglesia_id'])->where('anio', $row['anio'])->where('mes', $row['mes'])
                    ->lockForUpdate()->first();
                $puedeSustituir = $conteo && ($conteo->es_sintetico
                    ? $reemplazarSinteticos
                    : $reemplazar && $conteo->estado === 'borrador');
                if ($conteo && ! $puedeSustituir) {
                    throw ValidationException::withMessages([
                        'archivo_csv' => 'Importación cancelada: ya existe un corte para una iglesia y mes. Autorice expresamente la actualización de borradores o la sustitución de datos sintéticos. Los cortes reales validados o cerrados se conservan.',
                    ]);
                }
                $previous = $conteo?->getAttributes();
                $conteo ??= new ConteoMembresia;
                $conteo->fill([
                    ...$row,
                    'es_sintetico' => false,
                    'fuente_datos' => $validated['fuente_datos'],
                    'version_datos' => $validated['version_datos'],
                    'archivo_origen' => $sourceFile,
                    'hash_archivo' => $fileHash,
                    'observaciones_calidad' => $validated['observaciones_calidad'] ?? null,
                    'registrado_por' => $userId,
                    'validado_por' => $userId,
                    'fecha_validacion' => now(),
                    'observacion_validacion' => 'Importación de fuente autorizada confirmada por el responsable institucional.',
                ]);
                $conteo->save();
                $motivo = ($previous['es_sintetico'] ?? false)
                    ? 'Sustitución explícita de datos sintéticos por histórico institucional autorizado'
                    : 'Importación de histórico autorizado';
                $registros->registrarRevision($conteo, $previous, $request->user(), $motivo);
            }
        });

        $compuerta = $this->obtenerResumenCompuerta($request->user());
        $mensaje = 'Se importaron '.count($rows)." registros históricos reales. Total de meses distritales: {$compuerta['total_meses']}.";
        $mensaje .= $compuerta['aprobada_validacion_real']
            ? " La serie cumple suficiencia, continuidad y cobertura de las {$compuerta['iglesias_esperadas']} iglesias para la evaluación temporal."
            : ' Revise la continuidad, cobertura y procedencia. El protocolo operativo requiere al menos 20 meses para evaluar un horizonte; no es una garantía de precisión.';

        return redirect()->route('conteos.index')->with('success', $mensaje);
    }

    public function regenerarFicticios(): never
    {
        abort(403, 'La generación de datos de prueba no puede reemplazar registros institucionales. Utilice las pruebas automatizadas aisladas.');
    }

    private function iglesiasPermitidas(User $user): Collection
    {
        $query = Iglesia::query()->where('estado', 'activo')->orderBy('nombre');

        if ($user->isLocal()) {
            $query->whereKey($user->iglesia_id);
        } elseif ($user->isCircuito()) {
            $query->where('circuito_id', $user->circuito_id);
        }

        return $query->get();
    }

    private function parseNonNegativeInteger(mixed $value): ?int
    {
        $parsed = filter_var(trim((string) $value), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);

        return $parsed === false ? null : (int) $parsed;
    }
}
