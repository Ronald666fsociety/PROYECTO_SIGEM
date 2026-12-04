@extends('layouts.app')
@section('title', 'Circulares internas')
@section('page_title', 'Circulares internas')
@section('content')
<div class="callout-didactic">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h6 fw-bold mb-1"><i class="bi bi-envelope-paper-fill text-primary me-1" aria-hidden="true"></i> Bandeja de circulares</h2>
            <p class="text-muted small mb-0">Abre el asunto para leer la circular y consultar sus adjuntos.</p>
        </div>
        @if(auth()->user()->puedePublicarCirculares())
            <a href="{{ route('comunicaciones.create') }}" class="btn btn-sigem"><i class="bi bi-pencil-square"></i> Publicar circular</a>
        @endif
    </div>
</div>

<div class="card card-outline card-primary mb-4">
    <div class="card-header"><i class="bi bi-inbox-fill text-primary"></i> Recibidas ({{ $recibidas->total() }})</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Fecha</th><th>Remitente</th><th>Asunto</th><th>Destino</th><th>Prioridad</th></tr></thead>
            <tbody>
                @forelse($recibidas as $mensaje)
                <tr class="{{ $mensaje->leida_por_usuario ? '' : 'table-primary' }}">
                    <td class="text-nowrap">{{ $mensaje->fecha_envio->format('d/m/Y H:i') }}</td>
                    <td class="fw-medium">{{ $mensaje->remitente->name }}</td>
                    <td>
                        <a class="k-table-link fw-bold" href="{{ route('comunicaciones.show', $mensaje) }}">{{ $mensaje->titulo }}</a>
                        @unless($mensaje->leida_por_usuario)
                            <span class="badge bg-primary ms-1">Sin leer</span>
                        @endunless
                        @if($mensaje->tiene_imagen)
                            <span class="badge text-bg-warning ms-1" title="Contiene una imagen adjunta">
                                <i class="bi bi-file-earmark-image" aria-hidden="true"></i> Imagen adjunta
                            </span>
                        @endif
                        <br><small class="text-muted">{{ ucfirst($mensaje->tipo) }}</small>
                    </td>
                    <td>{{ $mensaje->iglesia?->nombre ?? $mensaje->circuito?->nombre ?? 'Distrito' }}</td>
                    <td><span class="badge text-bg-{{ $mensaje->prioridad === 'urgente' ? 'danger' : 'secondary' }}">{{ ucfirst($mensaje->prioridad) }}</span></td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted py-4">No tiene comunicaciones recibidas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($recibidas->hasPages())<div class="card-footer bg-white">{{ $recibidas->links() }}</div>@endif
</div>

<div class="card card-outline card-info">
    <div class="card-header"><i class="bi bi-send-check-fill text-info"></i> Enviadas ({{ $enviadas->total() }})</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Fecha</th><th>Asunto</th><th>Destino</th><th>Destinatarios</th><th></th></tr></thead>
            <tbody>
                @forelse($enviadas as $mensaje)
                <tr>
                    <td class="text-nowrap">{{ $mensaje->fecha_envio->format('d/m/Y H:i') }}</td>
                    <td>
                        <strong>{{ $mensaje->titulo }}</strong>
                        @if($mensaje->tiene_imagen)
                            <span class="badge text-bg-warning ms-1" title="Contiene una imagen adjunta">
                                <i class="bi bi-file-earmark-image" aria-hidden="true"></i> Imagen adjunta
                            </span>
                        @endif
                        <br><small class="text-muted">{{ ucfirst($mensaje->tipo) }}</small>
                    </td>
                    <td>{{ $mensaje->iglesia?->nombre ?? $mensaje->circuito?->nombre ?? 'Distrito' }}</td>
                    <td><span class="badge text-bg-light border text-dark">{{ $mensaje->destinatarios_count }}</span></td>
                    <td class="text-end"><a href="{{ route('comunicaciones.show', $mensaje) }}" class="btn btn-sm btn-sigem-outline"><i class="bi bi-eye"></i> Ver</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted py-4">No ha enviado comunicaciones.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($enviadas->hasPages())<div class="card-footer bg-white">{{ $enviadas->links() }}</div>@endif
</div>
@endsection
