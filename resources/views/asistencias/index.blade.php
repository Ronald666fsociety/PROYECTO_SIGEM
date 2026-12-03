@extends('layouts.app')
@section('title', 'Asistencia mensual')
@section('page_title', 'Registro mensual de asistencia')
@section('content')
<div class="callout-didactic">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h6 class="fw-bold mb-1"><i class="bi bi-calendar-check-fill text-info me-1"></i> Diferencia entre asistencia y membresía</h6>
            <p class="text-muted small mb-0">
                La asistencia suma participaciones en las reuniones del mes. Una misma persona puede asistir varias veces; este total no representa miembros únicos ni alimenta Holt.
            </p>
        </div>
        @if(auth()->user()->hasAccesoDistrito() || auth()->user()->isLocal())
            <a href="{{ route('asistencias.create') }}" class="btn btn-sigem text-nowrap">
                <i class="bi bi-plus-circle"></i> Registrar asistencia
            </a>
        @endif
    </div>
</div>

<div class="card card-outline card-info">
    <div class="card-header">
        <i class="bi bi-table text-info"></i> Historial de asistencia mensual ({{ $asistencias->total() }})
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Periodo</th>
                    <th>Iglesia</th>
                    <th>Total de asistencias</th>
                    <th>Reuniones</th>
                    <th>Procedencia</th>
                    <th>Responsable</th>
                </tr>
            </thead>
            <tbody>
                @forelse($asistencias as $asistencia)
                <tr>
                    <td class="fw-bold">{{ sprintf('%02d/%04d', $asistencia->mes, $asistencia->anio) }}</td>
                    <td class="fw-semibold">{{ $asistencia->iglesia->nombre }}</td>
                    <td><span class="fw-bold text-primary">{{ number_format($asistencia->total_asistencias) }}</span></td>
                    <td><span class="badge text-bg-light border text-dark">{{ $asistencia->numero_reuniones }} reuniones</span></td>
                    <td>
                        <span class="badge text-bg-{{ $asistencia->es_sintetico ? 'warning' : 'success' }}">
                            {{ $asistencia->es_sintetico ? 'Prueba funcional' : 'Registro real' }}
                        </span>
                        <div><small class="text-muted">{{ $asistencia->fuente_datos }}</small></div>
                    </td>
                    <td>{{ $asistencia->registrador?->name ?? 'Sin responsable' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No hay registros de asistencia en su ámbito.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($asistencias->hasPages())
    <div class="card-footer bg-white">{{ $asistencias->links() }}</div>
    @endif
</div>
@endsection
