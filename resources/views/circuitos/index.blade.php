@extends('layouts.app')

@section('title', 'Circuitos')
@section('page_title', 'Organización por circuitos')

@section('content')
<div class="territorio">
    <div class="territorio-toolbar">
        <nav class="territorio-nav" aria-label="Organización territorial">
            <a href="{{ route('iglesias.index') }}"><i class="bi bi-building" aria-hidden="true"></i> Iglesias</a>
            <a href="{{ route('circuitos.index') }}" aria-current="page"><i class="bi bi-diagram-3" aria-hidden="true"></i> Circuitos</a>
        </nav>
        <a href="{{ route('circuitos.create') }}" class="territorio-action territorio-action-primary">
            <i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo circuito
        </a>
    </div>

    <div class="territorio-results">
        <h2>{{ $circuitos->total() }} {{ $circuitos->total() === 1 ? 'circuito' : 'circuitos' }}</h2>
    </div>

    <div class="territorio-grid territorio-grid-circuitos">
        @forelse($circuitos as $circuito)
            <article class="territorio-card">
                <header class="territorio-card-heading">
                    <span class="territorio-icon territorio-icon-circuito" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
                    <div>
                        <h2>{{ $circuito->nombre }}</h2>
                        <p>{{ $circuito->codigo }}</p>
                    </div>
                    <span class="territorio-status" data-estado="{{ $circuito->estado }}">{{ ucfirst($circuito->estado) }}</span>
                </header>

                <dl class="territorio-card-stats">
                    <div><dt>Iglesias registradas</dt><dd>{{ $circuito->iglesias_count }}</dd></div>
                    <div><dt>Usuarios asignados</dt><dd>{{ $circuito->usuarios_count }}</dd></div>
                </dl>

                @if($circuito->responsable_nombre)
                    <dl class="territorio-card-data">
                        <div><dt>Responsable</dt><dd>{{ $circuito->responsable_nombre }}</dd></div>
                    </dl>
                @endif
                @if($circuito->descripcion)
                    <p class="territorio-card-description">{{ $circuito->descripcion }}</p>
                @endif

                <footer class="territorio-card-footer">
                    <a href="{{ route('iglesias.index', ['circuito_id' => $circuito->id]) }}" class="territorio-action territorio-action-primary" aria-label="Ver iglesias de {{ $circuito->nombre }}">
                        Ver iglesias <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                    <a href="{{ route('circuitos.edit', $circuito) }}" class="territorio-action" aria-label="Editar {{ $circuito->nombre }}">
                        <i class="bi bi-pencil" aria-hidden="true"></i> Editar
                    </a>
                </footer>
            </article>
        @empty
            <div class="territorio-empty">
                <i class="bi bi-diagram-3" aria-hidden="true"></i>
                @if($circuitos->total() > 0)
                    <h2>Esta página no tiene circuitos</h2>
                    <a href="{{ $circuitos->url(1) }}" class="territorio-action">Volver a la primera página</a>
                @else
                    <h2>No hay circuitos registrados</h2>
                    <p>Registra un circuito para agrupar las iglesias del distrito.</p>
                @endif
            </div>
        @endforelse
    </div>

    @if($circuitos->hasPages())
        <div class="mt-4">{{ $circuitos->links() }}</div>
    @endif
</div>
@endsection
