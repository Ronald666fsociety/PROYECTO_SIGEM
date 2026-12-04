@extends('layouts.app')
@section('title', 'Cortes mensuales')
@section('page_title', 'Registro y validación de membresía')
@section('content')
<div class="callout-didactic">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h6 fw-bold mb-1"><i class="bi bi-info-circle-fill text-primary me-1" aria-hidden="true"></i> Preparación de la serie mensual</h2>
            <p class="text-muted small mb-0">
                Registros de tu ámbito autorizado. Los datos de prueba permanecen identificados; solo los cortes reales validados se utilizan para evaluar la precisión de Holt. La suficiencia para el pronóstico se determina con el protocolo temporal y la cobertura de la serie.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(!auth()->user()->isCircuito())
                <a href="{{ route('conteos.create') }}" class="btn btn-sigem"><i class="bi bi-plus-circle"></i> Registrar borrador mensual</a>
            @endif
            @if(auth()->user()->hasAccesoDistrito())
                <a href="{{ route('conteos.importar') }}" class="btn btn-sigem-outline"><i class="bi bi-cloud-arrow-up"></i> Importar históricos autorizados</a>
                <a href="{{ route('prediccion.index') }}" class="btn btn-outline-primary"><i class="bi bi-graph-up-arrow"></i> Evaluación de Holt</a>
            @endif
        </div>
    </div>
</div>

<div class="row mb-3">
    <div class="col-md-4">
        <div class="info-box h-100">
            <span class="info-box-icon text-bg-primary shadow-sm"><i class="bi bi-calendar2-check"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Meses con cortes validados</span>
                <span class="info-box-number">{{ $totalMesesDistritales }} <small class="fs-6 fw-normal text-muted">/ {{ $resumenCompuerta['requerido'] }} mín.</small></span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="info-box h-100">
            <span class="info-box-icon text-bg-{{ $resumenCompuerta['serie_continua'] ? 'success' : 'warning' }} shadow-sm"><i class="bi bi-arrow-repeat"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Continuidad mensual</span>
                <span class="info-box-number">{{ $resumenCompuerta['serie_continua'] ? 'Serie continua' : 'Pendiente' }}</span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="info-box h-100">
            <span class="info-box-icon text-bg-{{ $resumenCompuerta['cobertura_completa'] ? 'success' : 'warning' }} shadow-sm"><i class="bi bi-building-check"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Cobertura ({{ $resumenCompuerta['iglesias_esperadas'] }} iglesias)</span>
                <span class="info-box-number">{{ $resumenCompuerta['cobertura_completa'] ? 'Completa' : 'Incompleta' }}</span>
            </div>
        </div>
    </div>
</div>

<div class="card card-outline card-primary mb-4">
    <div class="card-header"><i class="bi bi-funnel text-primary"></i> Filtrar cortes mensuales</div>
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label for="filtro-corte-anio" class="form-label fw-semibold small">Año</label>
                <select id="filtro-corte-anio" name="anio" class="form-select">
                    <option value="">Todos</option>
                    @foreach($anios as $anio)
                        <option value="{{ $anio }}" @selected(request('anio') == $anio)>{{ $anio }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="filtro-corte-estado" class="form-label fw-semibold small">Estado</label>
                <select id="filtro-corte-estado" name="estado" class="form-select">
                    <option value="">Todos</option>
                    @foreach(['borrador','validado','cerrado'] as $estado)
                        <option value="{{ $estado }}" @selected(request('estado') == $estado)>{{ ucfirst($estado) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="filtro-corte-iglesia" class="form-label fw-semibold small">Iglesia</label>
                <select id="filtro-corte-iglesia" name="iglesia_id" class="form-select">
                    <option value="">Mi ámbito</option>
                    @foreach($iglesias as $iglesia)
                        <option value="{{ $iglesia->id }}" @selected(request('iglesia_id') == $iglesia->id)>{{ $iglesia->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-sigem w-100"><i class="bi bi-search"></i> Consultar</button>
            </div>
        </form>
        @if(request()->filled('anio') || request()->filled('estado') || request()->filled('iglesia_id'))
            <a href="{{ route('conteos.index') }}" class="btn btn-sm btn-outline-secondary mt-3">Limpiar filtros</a>
        @endif
    </div>
</div>

<div class="card card-outline card-primary">
    <div class="card-header">
        <i class="bi bi-table text-primary"></i> Historial de cortes registrados ({{ $conteos->total() }})
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Periodo</th>
                    <th>Iglesia</th>
                    <th>Miembros registrados</th>
                    <th>Estado y procedencia</th>
                    <th>Validación</th>
                </tr>
            </thead>
            <tbody>
                @forelse($conteos as $conteo)
                <tr>
                    <td>
                        <div class="fw-bold text-dark">{{ $conteo->periodo }}</div>
                        <small class="text-muted">{{ $conteo->fecha_corte?->format('d/m/Y') }}</small>
                    </td>
                    <td>
                        <div class="fw-semibold">{{ $conteo->iglesia?->nombre }}</div>
                        <small class="text-muted">{{ $conteo->iglesia?->circuito?->nombre }}</small>
                    </td>
                    <td><span class="fs-6 fw-bold text-primary">{{ number_format($conteo->total_activos) }}</span></td>
                    <td>
                        <span class="badge text-bg-{{ $conteo->estado === 'validado' ? 'success' : ($conteo->estado === 'cerrado' ? 'secondary' : 'warning') }} mb-1">
                            {{ ucfirst($conteo->estado) }}
                        </span>
                        <span class="badge text-bg-{{ $conteo->es_sintetico ? 'light border text-dark' : 'info bg-opacity-25 text-dark' }}">
                            {{ $conteo->es_sintetico ? 'PRUEBA FUNCIONAL' : 'Registro institucional' }}
                        </span>
                        <div><small class="text-muted">{{ $conteo->fuente_datos }}</small></div>
                    </td>
                    <td>
                        <a class="btn btn-sm btn-outline-secondary mb-1" href="{{ route('conteos.revisiones', $conteo) }}">
                            Ver revisiones<span class="visually-hidden"> de {{ $conteo->iglesia?->nombre }}, {{ $conteo->periodo }}</span>
                        </a>
                        @if($conteo->validado_por)
                            <div class="small fw-semibold text-success"><i class="bi bi-patch-check-fill me-1"></i>{{ $conteo->validador?->name }}</div>
                            <small class="text-muted">{{ $conteo->fecha_validacion?->format('d/m/Y H:i') }}</small>
                        @endif
                        @if(auth()->user()->puedeValidarConteos() && $conteo->estado === 'borrador')
                            <form action="{{ route('conteos.validar', $conteo) }}" method="POST" class="mt-1">
                                @csrf @method('PATCH')
                                <input type="hidden" name="estado" value="validado">
                                <label class="small text-muted d-block mb-1">Observación de revisión
                                    <input name="observacion" class="form-control form-control-sm mt-1" maxlength="500" placeholder="Opcional...">
                                </label>
                                <button class="btn btn-sm btn-outline-success"><i class="bi bi-check2-circle"></i> Validar corte revisado</button>
                            </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted py-4">No hay cortes en el ámbito y filtros seleccionados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($conteos->hasPages())
    <div class="card-footer bg-white">{{ $conteos->withQueryString()->links() }}</div>
    @endif
</div>
@endsection
