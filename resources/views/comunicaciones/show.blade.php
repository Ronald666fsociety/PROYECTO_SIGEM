@extends('layouts.app')
@section('title', $comunicacion->titulo)
@section('page_title', 'Detalle de comunicación')
@section('content')
<div class="mb-4"><a href="{{ route('comunicaciones.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Volver</a></div>
<div class="card">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between gap-3 mb-3">
            <div>
                <div class="text-muted small">{{ ucfirst($comunicacion->tipo) }} · {{ $comunicacion->fecha_envio->format('d/m/Y H:i') }}</div>
                <h3 class="fw-bold mb-1">{{ $comunicacion->titulo }}</h3>
                <div class="text-muted">De: {{ $comunicacion->remitente->name }} · Para: {{ $comunicacion->iglesia?->nombre ?? $comunicacion->circuito?->nombre ?? 'Distrito Kollasuyo' }}</div>
            </div>
            <span class="badge align-self-start text-bg-{{ $comunicacion->prioridad === 'urgente' ? 'danger' : 'secondary' }}">{{ ucfirst($comunicacion->prioridad) }}</span>
        </div>
        <hr>
        <div style="white-space: pre-line; line-height: 1.7;">{{ $comunicacion->contenido }}</div>
        @if($comunicacion->tiene_imagen)
            <div class="mt-4 pt-3 border-top">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h6 class="fw-bold mb-0 text-primary">
                        <i class="bi bi-patch-check-fill me-1"></i> Evidencia Documental: Nota con Firmas Autorizadas
                    </h6>
                    <a href="{{ $comunicacion->imagen_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-sigem-outline">
                        <i class="bi bi-arrows-fullscreen me-1"></i> Abrir imagen completa
                    </a>
                </div>
                <div class="p-3 bg-light border rounded-3 text-center">
                    <a href="{{ $comunicacion->imagen_url }}" target="_blank" rel="noopener">
                        <img src="{{ $comunicacion->imagen_url }}" alt="Nota firmada de {{ $comunicacion->titulo }}" class="img-fluid rounded shadow-sm border" style="max-height: 540px; object-fit: contain;">
                    </a>
                </div>
            </div>
        @endif
        @if(Auth::user()->puedePublicarCirculares())
            <div class="mt-4 pt-3 border-top">
                <form method="POST" action="{{ route('comunicaciones.evidencia', $comunicacion) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-8">
                        <label for="imagen_evidencia" class="form-label small fw-semibold mb-1">
                            <i class="bi bi-camera-fill text-primary me-1"></i>
                            {{ $comunicacion->tiene_imagen ? 'Actualizar imagen de la nota con firmas' : 'Adjuntar imagen de la nota con firmas (Evidencia)' }}
                        </label>
                        <input type="file" id="imagen_evidencia" name="imagen_evidencia" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-sigem btn-sm w-100">
                            <i class="bi bi-cloud-arrow-up me-1"></i> {{ $comunicacion->tiene_imagen ? 'Reemplazar evidencia' : 'Subir nota firmada' }}
                        </button>
                    </div>
                </form>
            </div>
        @endif
        @if((int) $comunicacion->remitente_id === (int) Auth::id())
            <hr>
            <small class="text-muted">Destinatarios registrados: {{ $comunicacion->destinatarios->count() }} · Leídos: {{ $comunicacion->destinatarios->where('leido', true)->count() }}</small>
        @endif
    </div>
</div>
@endsection
