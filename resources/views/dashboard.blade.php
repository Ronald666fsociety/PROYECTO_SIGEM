@extends('layouts.app')
@section('title', 'Panel principal')
@section('page_title', 'Panel principal de membresías')
@section('content')
<!-- Didactic Welcome & Workflow Guide -->
<div class="callout-didactic">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge text-bg-primary">{{ Auth::user()->rol_display }}</span>
                <span class="text-muted small">Ámbito: {{ auth()->user()->isLocal() ? 'Iglesia local asignada' : (auth()->user()->isCircuito() ? 'Circuito asignado' : 'Distrito Kollasuyo completo') }}</span>
            </div>
            <h5 class="fw-bold mb-1 text-dark">Bienvenido, {{ Auth::user()->name }}</h5>
            <p class="text-muted small mb-0">
                Los indicadores muestran exclusivamente cortes reales validados. La asistencia mensual se gestiona por separado para preservar la calidad de la serie histórica.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="step-pill"><span class="step-pill-num">1</span> Registrar borrador</span>
            <span class="step-pill"><span class="step-pill-num">2</span> Validar corte</span>
            <span class="step-pill"><span class="step-pill-num">3</span> Evaluar en Holt</span>
        </div>
    </div>
</div>

<!-- AdminLTE 4 Small Boxes (KPI Widgets) -->
<div class="row">
    <div class="col-lg-3 col-6">
        <div class="small-box text-bg-primary">
            <div class="inner">
                <h3>{{ $totalActual === null ? 'Sin dato' : number_format($totalActual) }}</h3>
                <p>Miembros registrados ({{ $ultimoConteo?->periodo ?? 'Sin cortes' }})</p>
            </div>
            <i class="small-box-icon bi bi-people-fill"></i>
            <a href="{{ route('conteos.index') }}" class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                Consultar cortes <i class="bi bi-arrow-right-circle ms-1"></i>
            </a>
        </div>
    </div>

    <div class="col-lg-3 col-6">
        <div class="small-box text-bg-success">
            <div class="inner">
                <h3>{{ $corte->count() }} / {{ $iglesias->count() }}</h3>
                <p>Cobertura de iglesias del ámbito</p>
            </div>
            <i class="small-box-icon bi bi-building-check"></i>
            <a href="{{ route('iglesias.index') }}" class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                Ver iglesias <i class="bi bi-arrow-right-circle ms-1"></i>
            </a>
        </div>
    </div>

    <div class="col-lg-3 col-6">
        <div class="small-box text-bg-warning">
            <div class="inner">
                <h3>{{ $borradores }}</h3>
                <p>Borradores · {{ $pruebas }} de prueba</p>
            </div>
            <i class="small-box-icon bi bi-clipboard-data"></i>
            <a href="{{ route('conteos.index') }}" class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                Revisar pendientes <i class="bi bi-arrow-right-circle ms-1"></i>
            </a>
        </div>
    </div>

    <div class="col-lg-3 col-6">
        <div class="small-box text-bg-info">
            <div class="inner">
                <h3>{{ $asistencias }}</h3>
                <p>Registros de asistencia mensual</p>
            </div>
            <i class="small-box-icon bi bi-calendar-check"></i>
            <a href="{{ route('asistencias.index') }}" class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                Ver asistencias <i class="bi bi-arrow-right-circle ms-1"></i>
            </a>
        </div>
    </div>
</div>

<!-- Interactive Chart + Quick Actions Row -->
<div class="row">
    <div class="col-lg-8">
        <div class="card card-outline card-primary h-100">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-graph-up text-primary me-1"></i> Evolución reciente de membresía validada</h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse" title="Contraer">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                @if($serie->isNotEmpty())
                    <div style="height: 270px;"><canvas id="dashboardSerieChart"></canvas></div>
                @else
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-bar-chart fs-1 d-block mb-2 opacity-50"></i>
                        <p class="mb-0">Aún no existen cortes reales validados en tu ámbito para graficar. Los periodos ausentes no se reemplazan por cero.</p>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card card-outline card-info h-100">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-lightning-charge-fill text-info me-1"></i> Acciones rápidas</h3>
            </div>
            <div class="card-body d-flex flex-column justify-content-between gap-3">
                <div class="d-grid gap-2">
                    <a class="btn btn-sigem" href="{{ route('conteos.index') }}">
                        <i class="bi bi-clipboard-data"></i> Consultar cortes mensuales
                    </a>
                    @if(!auth()->user()->isCircuito())
                        <a class="btn btn-sigem-outline" href="{{ route('conteos.create') }}">
                            <i class="bi bi-plus-circle"></i> Registrar borrador mensual
                        </a>
                    @endif
                    <a class="btn btn-outline-primary" href="{{ route('asistencias.index') }}">
                        <i class="bi bi-calendar-check"></i> Asistencia mensual
                    </a>
                    <a class="btn btn-outline-secondary" href="/movil/">
                        <i class="bi bi-phone"></i> Abrir aplicativo móvil
                    </a>
                </div>
                <div class="p-3 rounded-3 bg-light border small text-muted">
                    <i class="bi bi-info-circle-fill text-primary me-1"></i>
                    <strong>Criterio metodológico:</strong> Una suma con cobertura parcial no representa el total del distrito; verifica siempre la relación de iglesias reportadas.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Últimos cortes reales validados -->
<div class="card card-outline card-primary mt-3 mb-4">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-table text-primary me-1"></i> Últimos cortes reales validados</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse" title="Contraer">
                <i class="bi bi-dash-lg"></i>
            </button>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Periodo</th>
                        <th>Miembros registrados</th>
                        <th>Iglesias con dato</th>
                        <th>Cobertura</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($serie as $fila)
                    @php
                        $pct = $iglesias->count() > 0 ? round(($fila->cobertura / $iglesias->count()) * 100) : 0;
                    @endphp
                    <tr>
                        <td class="fw-semibold">{{ $fila->periodo }}</td>
                        <td class="fw-bold text-primary">{{ number_format($fila->total_activos) }}</td>
                        <td>{{ $fila->cobertura }} / {{ $iglesias->count() }}</td>
                        <td style="min-width:140px;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1" style="height:6px;">
                                    <div class="progress-bar {{ $pct === 100.0 ? 'bg-success' : 'bg-warning' }}" style="width: {{ $pct }}%"></div>
                                </div>
                                <small class="text-muted fw-semibold">{{ $pct }}%</small>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="text-muted text-center py-4">Sin registros reales validados. No se reemplazan periodos ausentes por cero.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-7">
        <div class="card card-outline card-info">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-envelope-fill text-info me-1"></i> Circulares internas</h3>
                <div class="card-tools">
                    <a href="{{ route('comunicaciones.index') }}" class="btn btn-sm btn-outline-primary">Ver todas</a>
                </div>
            </div>
            <div class="list-group list-group-flush">
                @forelse($circulares as $circular)
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3" href="{{ route('comunicaciones.show', $circular) }}">
                    <div>
                        <div class="fw-semibold text-dark">{{ $circular->titulo }}</div>
                        <small class="text-muted">{{ $circular->fecha_envio?->format('d/m/Y H:i') }}</small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        @if($circular->tiene_imagen)
                            <span class="badge text-bg-warning"><i class="bi bi-file-earmark-image me-1"></i> Nota firmada</span>
                        @endif
                        <span class="badge text-bg-{{ $circular->prioridad === 'urgente' ? 'danger' : 'secondary' }}">{{ ucfirst($circular->prioridad) }}</span>
                    </div>
                </a>
                @empty
                <div class="list-group-item text-muted py-3">No hay circulares para tu ámbito.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card card-outline card-secondary">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-journal-check text-secondary me-1"></i> Asistencia y membresía</h3>
            </div>
            <div class="card-body">
                <div class="info-box bg-light shadow-none border mb-3">
                    <span class="info-box-icon text-bg-info"><i class="bi bi-calendar2-week"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Registros de asistencia</span>
                        <span class="info-box-number">{{ $asistencias }}</span>
                    </div>
                </div>
                <p class="text-muted small mb-0">La asistencia acumulada se conserva por separado y no se utiliza como cantidad de miembros para Holt.</p>
            </div>
        </div>
    </div>
</div>

@if(auth()->user()->hasAccesoDistrito())
<div class="card card-outline card-warning mt-2">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-graph-up-arrow text-warning me-1"></i> Modelo estadístico de Holt</h3>
    </div>
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="fw-bold text-dark">{{ $prediccion?->estado_evaluacion_display ?? 'Sin ejecuciones registradas' }}</div>
            <small class="text-muted">Protocolo exploratorio de evaluación temporal sobre los cortes mensuales validados.</small>
        </div>
        <a class="btn btn-sigem" href="{{ route('prediccion.index') }}">
            <i class="bi bi-sliders"></i> Revisar evaluación y estimaciones
        </a>
    </div>
</div>
@endif
@endsection

@push('scripts')
@if($serie->isNotEmpty())
<script>
document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('dashboardSerieChart');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const gradient = ctx.createLinearGradient(0, 0, 0, 260);
    gradient.addColorStop(0, 'rgba(26, 58, 92, 0.25)');
    gradient.addColorStop(1, 'rgba(26, 58, 92, 0.01)');

    const datos = {{ Illuminate\Support\Js::from($serie->map(fn ($fila) => [
        'periodo' => $fila->periodo,
        'total' => (int) $fila->total_activos,
    ])->values()) }};

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: datos.map(d => d.periodo),
            datasets: [{
                label: 'Miembros activos validados',
                data: datos.map(d => d.total),
                borderColor: '#1a3a5c',
                backgroundColor: gradient,
                borderWidth: 2.5,
                pointBackgroundColor: '#c49a2a',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 4.5,
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: false, grid: { color: '#f1f5f9' } }
            }
        }
    });
});
</script>
@endif
@endpush
