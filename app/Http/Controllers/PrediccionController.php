<?php

namespace App\Http\Controllers;

use App\Models\ConteoMembresia;
use App\Models\Prediccion;
use App\Models\PrediccionValor;
use App\Services\SerieHoltDemostracion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class PrediccionController extends Controller
{
    private function getPythonExecutable(): string
    {
        $configured = trim((string) config('sigem.python_executable', 'auto'));
        if ($configured !== '' && $configured !== 'auto') {
            return $configured;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $localAppData = getenv('LOCALAPPDATA');
            if (is_string($localAppData) && $localAppData !== '') {
                $patterns = [
                    $localAppData.'/Python/*/python.exe',
                    $localAppData.'/Programs/Python/Python*/python.exe',
                ];
                foreach ($patterns as $pattern) {
                    $candidates = glob($pattern) ?: [];
                    rsort($candidates, SORT_NATURAL);
                    if ($candidates !== []) {
                        return $candidates[0];
                    }
                }
            }

            return 'python';
        }

        return 'python3';
    }

    private function obtenerSerieHistorica(): Collection
    {
        return ConteoMembresia::query()
            ->where('estado', 'validado')
            ->when(config('sigem.demo_mode'), fn ($query) => $query->where('es_sintetico', true))
            ->select(
                'anio',
                'mes',
                DB::raw('SUM(total_activos) as total_activos'),
                DB::raw('COUNT(DISTINCT iglesia_id) as iglesias_reportadas'),
                DB::raw('COUNT(*) as registros_iglesia_mes'),
                DB::raw('GROUP_CONCAT(iglesia_id) as iglesias_incluidas'),
                DB::raw('GROUP_CONCAT(DISTINCT version_datos) as versiones_datos'),
                DB::raw('GROUP_CONCAT(DISTINCT fuente_datos) as fuentes_datos'),
                DB::raw('MAX(CASE WHEN es_sintetico = 1 THEN 1 ELSE 0 END) as contiene_sinteticos'),
            )
            ->groupBy('anio', 'mes')
            ->orderBy('anio')
            ->orderBy('mes')
            ->get();
    }

    public function index(): View
    {
        $predicciones = Prediccion::query()
            ->latest()
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'pagina_historial')
            ->withQueryString()
            ->fragment('historial-evaluaciones');
        $serieHistorica = $this->obtenerSerieHistorica();
        $horizonteMaximo = min(6, max(0, intdiv($serieHistorica->count() - 18, 2)));
        $ultimaPrediccion = Prediccion::query()
            ->latest()
            ->orderByDesc('id')
            ->with('valores')
            ->first();

        return view('prediccion.index', compact('predicciones', 'serieHistorica', 'ultimaPrediccion', 'horizonteMaximo'));
    }

    public function ejecutar(Request $request, SerieHoltDemostracion $demostracion): RedirectResponse|View
    {
        $esPruebaCsv = $request->routeIs('prediccion.probar-csv');
        $reglas = ['horizonte' => ['required', 'integer', 'between:1,6']];
        if ($esPruebaCsv) {
            abort_unless(app()->isLocal(), 404);
            $reglas['archivo_prueba'] = ['required', 'file', 'mimes:csv,txt', 'max:256'];
        }
        $validated = $request->validate($reglas);
        $serieHistorica = $esPruebaCsv
            ? $demostracion->leer($validated['archivo_prueba'])
            : $this->obtenerSerieHistorica();

        $horizonte = (int) $validated['horizonte'];
        $executionId = (string) Str::uuid();
        $inputPath = storage_path("app/prediccion_entrada_{$executionId}.json");
        $outputPath = storage_path("app/prediccion_resultado_{$executionId}.json");
        $pythonScript = base_path('python/holt_prediccion.py');
        $pythonExe = $this->getPythonExecutable();

        if (! is_file($pythonScript)) {
            return redirect()->route('prediccion.index')
                ->with('error', "El script predictivo no se encuentra en {$pythonScript}.");
        }

        file_put_contents($inputPath, json_encode([
            'serie' => $serieHistorica->map(fn ($fila): array => [
                'anio' => (int) $fila->anio,
                'mes' => (int) $fila->mes,
                'total_activos' => (float) $fila->total_activos,
                'iglesias_reportadas' => (int) $fila->iglesias_reportadas,
                'registros_iglesia_mes' => (int) $fila->registros_iglesia_mes,
                'registros_sinteticos' => (bool) $fila->contiene_sinteticos ? 1 : 0,
                'iglesias_incluidas' => array_map('intval', explode(',', (string) $fila->iglesias_incluidas)),
                'versiones_datos' => $fila->versiones_datos,
                'fuentes_datos' => $fila->fuentes_datos,
            ])->values()->all(),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        try {
            $result = Process::timeout(120)->run([
                $pythonExe,
                $pythonScript,
                '--input-json',
                $inputPath,
                '--horizonte',
                (string) $horizonte,
                '--output',
                $outputPath,
            ]);

            if (! is_file($outputPath)) {
                return redirect()->route('prediccion.index')
                    ->with('error', 'El motor no produjo un resultado. Revisa la disponibilidad del proceso Python y sus dependencias.');
            }

            $data = json_decode((string) file_get_contents($outputPath), true);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('prediccion.index')
                ->with('error', 'La evaluación no pudo completarse. No se registró un pronóstico.');
        } finally {
            @unlink($inputPath);
            @unlink($outputPath);
        }
        if (! is_array($data)) {
            return redirect()->route('prediccion.index')
                ->with('error', 'El motor predictivo devolvió un resultado ilegible.');
        }

        if (($data['estado'] ?? null) !== 'evaluado') {
            return redirect()->route('prediccion.index')
                ->with('error', 'Compuerta de calidad: '.($data['error'] ?? 'la serie no puede evaluarse.'));
        }

        foreach (['parametros', 'evaluacion_temporal', 'pronosticos', 'serie_historica', 'trazabilidad'] as $campo) {
            if (! isset($data[$campo]) || ! is_array($data[$campo])) {
                return redirect()->route('prediccion.index')
                    ->with('error', 'El resultado del motor está incompleto. No se registró un pronóstico.');
            }
        }
        if (empty($data['evaluacion_temporal']['evaluacion_completa']) || ! in_array($data['modo_datos'] ?? null, ['prueba_funcional', 'evaluacion_real'], true)) {
            return redirect()->route('prediccion.index')
                ->with('error', 'La comparación temporal está incompleta. No se registró un pronóstico.');
        }
        if ($esPruebaCsv && $data['modo_datos'] !== 'prueba_funcional') {
            return redirect()->route('prediccion.index')
                ->with('error', 'El motor no identificó el archivo como una serie de prueba.');
        }

        $resumenFinal = collect($data['evaluacion_temporal']['resumen_comprobacion_final'] ?? [])
            ->keyBy('metodo');
        $holt = $resumenFinal->get('holt', []);
        $ultimoValor = $resumenFinal->get('ultimo_valor', []);
        $suavizamientoSimple = $resumenFinal->get('suavizamiento_simple', []);
        $regresionLineal = $resumenFinal->get('regresion_lineal', []);
        $protocolo = $data['evaluacion_temporal']['protocolo'] ?? [];
        $fechaCorte = isset($data['parametros']['ultimo_corte'])
            ? $data['parametros']['ultimo_corte'].'-01'
            : null;
        $estado = $this->clasificarResultado($data);

        $prediccion = new Prediccion([
            'fecha_ejecucion' => now(),
            'modelo' => $data['modelo'],
            'alpha' => $data['parametros']['alpha'] ?? null,
            'beta' => $data['parametros']['beta'] ?? null,
            'mae' => $holt['mae'] ?? null,
            'rmse' => $holt['rmse'] ?? null,
            'mae_linea_base' => $ultimoValor['mae'] ?? null,
            'rmse_linea_base' => $ultimoValor['rmse'] ?? null,
            'mae_suavizamiento_simple' => $suavizamientoSimple['mae'] ?? null,
            'rmse_suavizamiento_simple' => $suavizamientoSimple['rmse'] ?? null,
            'mae_regresion_lineal' => $regresionLineal['mae'] ?? null,
            'rmse_regresion_lineal' => $regresionLineal['rmse'] ?? null,
            'ventanas_evaluadas' => $protocolo['numero_origenes_desarrollo'] ?? 0,
            'ventanas_superadas' => 0,
            'meses_entrenamiento' => $data['parametros']['meses_entrenamiento_final'] ?? 0,
            'horizonte_meses' => $data['parametros']['horizonte_meses'] ?? 6,
            'estado' => $estado,
            'modo_datos' => $data['modo_datos'],
            'mejor_metodo' => $data['metricas']['mejor_metodo'] ?? null,
            'observaciones' => $data['observaciones'],
            'resultados_validacion' => [
                ...$data['evaluacion_temporal'],
                'pronosticos_por_metodo' => $data['pronosticos_por_metodo'] ?? [],
                'serie_historica' => $data['serie_historica'],
                'trazabilidad' => $data['trazabilidad'],
                'advertencias' => $data['advertencias'] ?? [],
            ],
            'fecha_corte_datos' => $fechaCorte,
            'ejecutado_por' => $request->user()?->id,
        ]);
        $valores = collect($data['pronosticos'])->map(fn (array $pronostico): PrediccionValor => new PrediccionValor([
            'anio' => $pronostico['anio'],
            'mes' => $pronostico['mes'],
            'valor_predicho' => $pronostico['valor_predicho'],
            'valor_real' => null,
            'intervalo_inferior' => $pronostico['intervalo_aproximado_inferior'],
            'intervalo_superior' => $pronostico['intervalo_aproximado_superior'],
            'crecimiento_absoluto' => $pronostico['crecimiento_absoluto'],
            'crecimiento_porcentual' => $pronostico['crecimiento_porcentual'],
        ]));

        if ($esPruebaCsv) {
            $prediccion->created_at = $prediccion->fecha_ejecucion;
            $prediccion->setRelation('valores', $valores);

            return $this->mostrarResultado($prediccion);
        }

        DB::transaction(function () use ($prediccion, $valores): void {
            $prediccion->save();
            $prediccion->valores()->saveMany($valores);
        });

        $mensaje = $data['modo_datos'] === 'prueba_funcional'
            ? 'Prueba funcional ejecutada con datos sintéticos; no constituye validación de precisión real.'
            : 'Evaluación temporal y pronóstico Holt registrados correctamente.';
        if (($data['parametros']['horizonte_meses'] ?? $horizonte) < $horizonte) {
            $mensaje .= ' El horizonte se limitó a '.$data['parametros']['horizonte_meses'].' meses por la historia disponible.';
        }

        return redirect()->route('prediccion.resultado', $prediccion)
            ->with('success', $mensaje);
    }

    public function resultado(int $id): View
    {
        return $this->mostrarResultado(Prediccion::with(['valores', 'ejecutador'])->findOrFail($id));
    }

    private function mostrarResultado(Prediccion $prediccion): View
    {
        $validacion = $prediccion->resultados_validacion ?? [];
        $serieHistorica = collect($validacion['serie_historica'] ?? [])
            ->map(fn (array $fila): object => (object) $fila);
        $comprobaciones = collect($validacion['registros_comprobacion_final'] ?? [])->groupBy('metodo');
        $proyecciones = $validacion['pronosticos_por_metodo'] ?? [];
        $proyecciones['holt'] = $prediccion->valores
            ->sortBy(fn (PrediccionValor $valor): int => $valor->anio * 12 + $valor->mes)
            ->map(fn (PrediccionValor $valor): array => [
                'periodo' => $valor->periodo,
                'valor' => (float) $valor->valor_predicho,
            ])->values()->all();

        $metodos = [];
        foreach (['holt', 'ultimo_valor', 'suavizamiento_simple', 'regresion_lineal'] as $metodo) {
            if (! empty($proyecciones[$metodo])) {
                $metodos[$metodo] = ['modo' => 'futuro', 'puntos' => $proyecciones[$metodo]];

                continue;
            }

            $comprobacion = $comprobaciones->get($metodo);
            if ($comprobacion?->isNotEmpty()) {
                $metodos[$metodo] = [
                    'modo' => 'comprobacion',
                    'puntos' => $comprobacion->sortBy('periodo_objetivo')->map(fn (array $fila): array => [
                        'periodo' => $fila['periodo_objetivo'],
                        'valor' => (float) $fila['prediccion'],
                        'real' => (float) $fila['real'],
                    ])->values()->all(),
                ];
            }
        }

        $datosGrafica = [
            'historico' => $serieHistorica->take(-12)->map(fn (object $corte): array => [
                'periodo' => $corte->periodo,
                'valor' => (float) $corte->total_activos,
            ])->values()->all(),
            'metodos' => $metodos,
        ];

        return view('prediccion.resultado', compact('prediccion', 'serieHistorica', 'datosGrafica'));
    }

    public function apiSerieHistorica(): JsonResponse
    {
        $meses = [
            1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
        ];
        $serie = $this->obtenerSerieHistorica()->map(fn ($fila): array => [
            'anio' => $fila->anio,
            'mes' => $fila->mes,
            'periodo' => ($meses[$fila->mes] ?? '')." {$fila->anio}",
            'total_activos' => (float) $fila->total_activos,
            'iglesias_reportadas' => (int) $fila->iglesias_reportadas,
            'contiene_sinteticos' => (bool) $fila->contiene_sinteticos,
        ]);

        return response()->json($serie);
    }

    public function apiUltimaPrediccion(): JsonResponse
    {
        $prediccion = Prediccion::query()
            ->latest()
            ->with('valores')
            ->first();

        return response()->json($prediccion);
    }

    /**
     * Clasifica la ejecución sin confundir una prueba sintética con validación real.
     *
     * @param  array<string, mixed>  $data
     */
    private function clasificarResultado(array $data): string
    {
        if (($data['modo_datos'] ?? null) === 'prueba_funcional') {
            return 'pendiente';
        }

        return 'pendiente';
    }
}
