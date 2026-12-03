@extends('layouts.app')

@section('title', 'Evaluación predictiva')
@section('page_title', 'Modelo estadístico de Holt')

@section('content')
@php
    $contieneSinteticos = $serieHistorica->contains(fn ($corte) => (bool) $corte->contiene_sinteticos);
    $nombresMetodos = [
        'holt' => 'Holt lineal',
        'ultimo_valor' => 'Último valor observado',
        'suavizamiento_simple' => 'Suavizamiento exponencial simple',
        'regresion_lineal' => 'Regresión lineal temporal',
    ];
@endphp

<div class="card mb-4" style="border-left:4px solid var(--sigem-accent);">
    <div class="card-body">
        <div class="d-flex align-items-start gap-3">
            <div class="d-flex align-items-center justify-content-center text-white flex-shrink-0" style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#c49a2a,#dbb548);">
                <i class="bi bi-diagram-3-fill fs-5"></i>
            </div>
            <div>
                <h6 class="fw-bold mb-2">Evaluación temporal de la membresía registrada</h6>
                <p class="mb-2 text-muted" style="font-size:.84rem;line-height:1.6;">
                    La plataforma utiliza únicamente cortes mensuales validados, con una cobertura comparable de las iglesias. La asistencia se registra por separado y no alimenta a Holt. Antes de ejecutar, se comprueban la continuidad, la cobertura y el origen real o sintético de los datos.
                </p>
                <p class="mb-0 text-muted" style="font-size:.84rem;line-height:1.6;">
                    El protocolo operativo inicial utiliza 18 meses de ajuste y reserva un bloque posterior para comprobación final. El horizonte se limita según la historia disponible, hasta seis meses. Es una política exploratoria de esta versión, no un mínimo universal de Holt. Se comparan cuatro métodos con el Error Absoluto Medio y la Raíz del Error Cuadrático Medio, sin presuponer que Holt será superior.
                </p>
            </div>
        </div>
    </div>
</div>

@if($contieneSinteticos)
<div class="alert alert-warning d-flex gap-2 align-items-start" role="alert">
    <i class="bi bi-exclamation-triangle-fill"></i>
    <div>
        <strong>Modo de prueba funcional.</strong> La serie contiene registros sintéticos. Puede comprobarse el funcionamiento del módulo, pero la precisión solo podrá validarse cuando se carguen datos históricos reales, continuos y completos.
    </div>
</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-xl-4">
        <div class="card card-outline card-primary">
            <div class="card-header"><i class="bi bi-play-circle-fill text-primary"></i> Ejecutar evaluación</div>
            <div class="card-body">
                <form method="POST" action="{{ route('prediccion.ejecutar') }}" id="formPrediccion">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="horizonte">Horizonte del pronóstico final</label>
                        <select name="horizonte" id="horizonte" class="form-select" required>
                            @for($mes = 1; $mes <= $horizonteMaximo; $mes++)
                                <option value="{{ $mes }}" @selected($mes === $horizonteMaximo)>{{ $mes }} {{ $mes === 1 ? 'mes' : 'meses' }}</option>
                            @endfor
                            @if($horizonteMaximo === 0)
                                <option value="" selected>Historia insuficiente para el protocolo actual</option>
                            @endif
                        </select>
                        <div class="form-text">El límite disponible conserva meses posteriores para desarrollo y comprobación. Se verificará la comparabilidad antes de ejecutar.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Aporte integrado</label>
                        <input type="text" class="form-control" value="Holt lineal sin estacionalidad" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Serie disponible</label>
                        <input type="text" class="form-control" value="{{ $serieHistorica->count() }} totales mensuales distritales" readonly>
                        <div class="form-text">El motor verificará continuidad y cobertura de las 24 iglesias antes de evaluar.</div>
                    </div>
                    <button type="submit" class="btn btn-sigem w-100" id="btnEjecutar" @disabled($horizonteMaximo === 0)>
                        <i class="bi bi-play-fill me-1"></i> Evaluar y pronosticar
                    </button>
                </form>
            </div>
        </div>

        @if(app()->isLocal())
        <div class="card card-outline card-warning" id="prueba-csv">
            <div class="card-header"><i class="bi bi-file-earmark-spreadsheet text-primary"></i> Probar Holt con un CSV</div>
            <div class="card-body">
                <p class="text-muted small">Usa un archivo de demostración con conteos sintéticos. El resultado se muestra en pantalla y la prueba es temporal.</p>
                <form method="POST" action="{{ route('prediccion.probar-csv') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label for="archivo_prueba" class="form-label fw-semibold">Archivo CSV de prueba</label>
                        <input type="file" name="archivo_prueba" id="archivo_prueba" class="form-control" accept=".csv,.txt" required>
                    </div>
                    <div class="mb-3">
                        <label for="horizonte_prueba" class="form-label fw-semibold">Horizonte del pronóstico</label>
                        <select name="horizonte" id="horizonte_prueba" class="form-select" required>
                            @for($mes = 1; $mes <= 6; $mes++)
                                <option value="{{ $mes }}" @selected($mes === 6)>{{ $mes }} {{ $mes === 1 ? 'mes' : 'meses' }}</option>
                            @endfor
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sigem-outline w-100">Ejecutar prueba de Holt</button>
                </form>
            </div>
        </div>
        @endif

        @if($ultimaPrediccion)
        <div class="card card-outline card-info">
            <div class="card-header"><i class="bi bi-clipboard-data-fill text-primary"></i> Última evaluación</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Tipo de datos</span>
                    <span class="badge {{ $ultimaPrediccion->modo_datos === 'prueba_funcional' ? 'bg-warning text-dark' : 'bg-success' }}">
                        {{ $ultimaPrediccion->modo_datos === 'prueba_funcional' ? 'Sintéticos / prueba' : 'Históricos reales' }}
                    </span>
                </div>
                <div class="d-flex justify-content-between mb-2 gap-3">
                    <span class="text-muted">Conclusión</span>
                    <strong class="text-end">{{ $ultimaPrediccion->estado_evaluacion_display }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Menor error absoluto medio final</span>
                    <strong>{{ $nombresMetodos[$ultimaPrediccion->mejor_metodo] ?? 'Sin determinar' }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Error Absoluto Medio de Holt</span>
                    <strong>{{ number_format((float) $ultimaPrediccion->mae, 2) }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-3">
                    <span class="text-muted">Raíz del Error Cuadrático Medio de Holt</span>
                    <strong>{{ number_format((float) $ultimaPrediccion->rmse, 2) }}</strong>
                </div>
                <a href="{{ route('prediccion.resultado', $ultimaPrediccion) }}" class="btn btn-sigem-outline btn-sm w-100">
                    <i class="bi bi-eye-fill me-1"></i> Ver evaluación detallada
                </a>
            </div>
        </div>
        @endif
    </div>

    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-graph-up text-primary"></i> Serie mensual distrital de membresía activa</span>
                <span class="badge bg-light text-dark border">{{ $serieHistorica->count() }} meses</span>
            </div>
            <div class="card-body"><div style="height:380px;"><canvas id="chartHistorico"></canvas></div></div>
        </div>
    </div>
</div>

<div class="card" id="historial-evaluaciones">
    <div class="card-header"><i class="bi bi-clock-history text-primary"></i> Historial de evaluaciones</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Datos</th>
                        <th>Conclusión</th>
                        <th>Menor error absoluto medio final</th>
                        <th>Error Absoluto Medio de Holt</th>
                        <th>Raíz del Error Cuadrático Medio de Holt</th>
                        <th>Orígenes de desarrollo</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($predicciones as $evaluacion)
                    <tr>
                        <td>{{ $evaluacion->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $evaluacion->modo_datos === 'prueba_funcional' ? 'Prueba sintética' : 'Históricos reales' }}</td>
                        <td>{{ $evaluacion->estado_evaluacion_display }}</td>
                        <td>{{ $nombresMetodos[$evaluacion->mejor_metodo] ?? 'No registrado' }}</td>
                        <td>{{ number_format((float) $evaluacion->mae, 2) }}</td>
                        <td>{{ number_format((float) $evaluacion->rmse, 2) }}</td>
                        <td>{{ $evaluacion->ventanas_evaluadas }}</td>
                        <td><a href="{{ route('prediccion.resultado', $evaluacion) }}" class="btn btn-sigem-outline btn-sm"><i class="bi bi-eye-fill"></i> Ver</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Todavía no existen evaluaciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($predicciones->hasPages())
    <div class="card-footer bg-white">{{ $predicciones->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const serie = {{ Illuminate\Support\Js::from($serieHistorica->map(fn ($corte) => [
        'periodo' => $corte->periodo,
        'total' => (float) $corte->total_activos,
    ])->values()) }};

    new Chart(document.getElementById('chartHistorico').getContext('2d'), {
        type: 'line',
        data: {
            labels: serie.map(corte => corte.periodo),
            datasets: [{
                label: 'Membresía activa registrada',
                data: serie.map(corte => corte.total),
                borderColor: '#1a3a5c',
                backgroundColor: 'rgba(26,58,92,.06)',
                borderWidth: 2,
                fill: true,
                pointRadius: 3,
                tension: .25,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 18, maxRotation: 45 } },
                y: { grid: { color: '#f1f5f9' } }
            }
        }
    });

    document.getElementById('formPrediccion')?.addEventListener('submit', function () {
        const boton = document.getElementById('btnEjecutar');
        boton.disabled = true;
        boton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Evaluando cuatro métodos...';
    });
});
</script>
@endpush
