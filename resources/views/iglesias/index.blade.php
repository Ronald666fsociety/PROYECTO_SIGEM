@extends('layouts.app')

@php
    $usuario = Auth::user();
    $esDistrital = $usuario->hasAccesoDistrito();
    $titulo = match ($usuario->rol) {
        'local' => 'Mi iglesia',
        'circuito' => 'Iglesias del circuito',
        default => 'Iglesias y circuitos',
    };
    $hayFiltros = $buscar !== '' || $circuitoId !== false;
    $circuitoSeleccionado = $circuitos->firstWhere('id', $circuitoId);
@endphp

@section('title', 'Iglesias')
@section('page_title', $titulo)

@section('content')
<div class="territorio">
    @if($esDistrital)
        <div class="territorio-toolbar">
            <nav class="territorio-nav" aria-label="Organización territorial">
                <a href="{{ route('iglesias.index') }}" aria-current="page"><i class="bi bi-building" aria-hidden="true"></i> Iglesias</a>
                <a href="{{ route('circuitos.index') }}"><i class="bi bi-diagram-3" aria-hidden="true"></i> Circuitos</a>
            </nav>
            <a href="{{ route('iglesias.create') }}" class="territorio-action territorio-action-primary">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva iglesia
            </a>
        </div>
    @endif

    @unless($usuario->isLocal())
        <form method="GET" action="{{ route('iglesias.index') }}" class="territorio-filters" aria-label="Filtros de iglesias">
            <div class="territorio-search">
                <label for="buscar-iglesia" class="form-label">Buscar iglesia</label>
                <input id="buscar-iglesia" type="search" name="buscar" value="{{ $buscar }}" class="form-control" maxlength="100" placeholder="Nombre, código o localidad">
            </div>
            @if($esDistrital)
                <div>
                    <label for="filtro-circuito" class="form-label">Circuito</label>
                    <select id="filtro-circuito" name="circuito_id" class="form-select">
                        <option value="">Todos los circuitos</option>
                        @foreach($circuitos as $circuito)
                            <option value="{{ $circuito->id }}" @selected($circuitoId === $circuito->id)>
                                {{ $circuito->nombre }}{{ $circuito->estado === 'inactivo' ? ' (inactivo)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="territorio-filter-actions">
                <button type="submit" class="territorio-action territorio-action-primary">
                    <i class="bi bi-search" aria-hidden="true"></i> Buscar
                </button>
                @if($hayFiltros)
                    <a href="{{ route('iglesias.index') }}" class="territorio-action">Limpiar</a>
                @endif
            </div>
        </form>
    @endunless

    @unless($usuario->isLocal())
        <div class="territorio-results">
            <h2>{{ $iglesias->total() }} {{ $iglesias->total() === 1 ? 'iglesia' : 'iglesias' }}</h2>
            @if($circuitoSeleccionado)
                <span>{{ $circuitoSeleccionado->nombre }}</span>
            @endif
        </div>
    @endunless

    <div class="territorio-grid">
        @forelse($iglesias as $iglesia)
            <article class="territorio-card">
                <header class="territorio-card-heading">
                    <span class="territorio-icon" aria-hidden="true"><i class="bi bi-building"></i></span>
                    <div>
                        <h2>{{ $iglesia->nombre }}</h2>
                        <p>{{ $iglesia->circuito?->nombre ?? 'Sin circuito asignado' }}</p>
                    </div>
                </header>

                <dl class="territorio-card-stats">
                    <div><dt>Miembros activos</dt><dd>{{ $iglesia->miembros_activos_count }}</dd></div>
                    <div><dt>Código</dt><dd>{{ $iglesia->codigo }}</dd></div>
                </dl>

                <dl class="territorio-card-data">
                    <div><dt>Pastor local</dt><dd>{{ $iglesia->pastor_nombre ?: 'Sin designar' }}</dd></div>
                    <div><dt>Localidad</dt><dd>{{ $iglesia->localidad ?: 'Sin registrar' }}</dd></div>
                </dl>

                <footer class="territorio-card-footer">
                    <span class="territorio-status" data-estado="{{ $iglesia->estado }}">{{ ucfirst($iglesia->estado) }}</span>
                    <a href="{{ route('iglesias.show', $iglesia) }}" class="territorio-action" aria-label="Ver ficha de {{ $iglesia->nombre }}">
                        Ver ficha <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                </footer>
            </article>
        @empty
            <div class="territorio-empty">
                <i class="bi bi-building" aria-hidden="true"></i>
                @if($iglesias->total() > 0)
                    <h2>Esta página no tiene iglesias</h2>
                    <a href="{{ $iglesias->url(1) }}" class="territorio-action">Volver a la primera página</a>
                @elseif($hayFiltros)
                    <h2>No se encontraron iglesias</h2>
                    <p>Prueba con otro nombre, código, localidad o circuito.</p>
                    <a href="{{ route('iglesias.index') }}" class="territorio-action">Quitar filtros</a>
                @else
                    <h2>No hay iglesias disponibles</h2>
                    <p>Las iglesias de tu ámbito aparecerán aquí.</p>
                    @if($esDistrital)
                        <a href="{{ route('iglesias.create') }}" class="territorio-action">Registrar iglesia</a>
                    @endif
                @endif
            </div>
        @endforelse
    </div>

    @if($iglesias->hasPages())
        <div class="mt-4">{{ $iglesias->links() }}</div>
    @endif
</div>
@endsection
