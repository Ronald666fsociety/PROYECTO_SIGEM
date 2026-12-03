@extends('layouts.app')
@section('title', 'Circuitos')
@section('page_title', 'Organización por circuitos')
@section('content')
<div class="callout-didactic">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h6 class="fw-bold mb-1"><i class="bi bi-diagram-3-fill text-primary me-1"></i> Estructura territorial del Distrito Kollasuyo</h6>
            <p class="text-muted small mb-0">Agrupación de congregaciones por circuito conexional para supervisión pastoral y consolidación de membresía.</p>
        </div>
        <a href="{{ route('circuitos.create') }}" class="btn btn-sigem"><i class="bi bi-plus-lg"></i> Nuevo circuito</a>
    </div>
</div>

<div class="row g-3">
@forelse($circuitos as $circuito)
<div class="col-lg-6">
    <div class="card card-outline card-primary h-100">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <span class="badge text-bg-light border text-dark me-2">{{ $circuito->codigo }}</span>
                <span class="fw-bold">{{ $circuito->nombre }}</span>
            </div>
            <span class="badge-status badge-{{ $circuito->estado }}">{{ ucfirst($circuito->estado) }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">{{ $circuito->descripcion ?: 'Circuito perteneciente al Distrito Kollasuyo.' }}</p>
            <div class="row g-2">
                <div class="col-6">
                    <div class="info-box bg-light shadow-none border mb-0">
                        <span class="info-box-icon text-bg-primary"><i class="bi bi-building"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Iglesias</span>
                            <span class="info-box-number">{{ $circuito->iglesias_count }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="info-box bg-light shadow-none border mb-0">
                        <span class="info-box-icon text-bg-info"><i class="bi bi-people"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Usuarios</span>
                            <span class="info-box-number">{{ $circuito->usuarios_count }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end">
            <a href="{{ route('circuitos.edit', $circuito) }}" class="btn btn-sm btn-sigem-outline"><i class="bi bi-pencil"></i> Editar circuito</a>
        </div>
    </div>
</div>
@empty
<div class="col-12"><div class="card"><div class="card-body text-center text-muted py-5">No hay circuitos registrados.</div></div></div>
@endforelse
</div>
<div class="mt-3">{{ $circuitos->links() }}</div>
@endsection
