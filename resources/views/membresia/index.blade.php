@extends('layouts.app')

@section('title', 'Membresía distrital')
@section('page_title', 'Registro general de membresía')

@section('content')
<div class="registro-membresia">
    <section class="card registro-membresia-filtros" aria-labelledby="titulo-filtros">
        <div class="card-body">
            <h2 class="h6 fw-bold mb-3" id="titulo-filtros">Filtrar miembros</h2>
            <form method="GET" action="{{ route('membresia.index') }}" class="registro-membresia-form">
                <div>
                    <label for="membresia-buscar" class="form-label">Buscar</label>
                    <input id="membresia-buscar" type="search" name="buscar" class="form-control"
                           placeholder="Nombre, apellido o CI" value="{{ $filtros['buscar'] ?? '' }}" maxlength="200">
                </div>
                @unless(auth()->user()->isLocal())
                    <div>
                        <label for="membresia-iglesia" class="form-label">{{ auth()->user()->isCircuito() ? 'Iglesia del circuito' : 'Iglesia' }}</label>
                        <select id="membresia-iglesia" name="iglesia_id" class="form-select">
                            <option value="">Todas las iglesias</option>
                            @foreach($iglesias as $iglesia)
                                <option value="{{ $iglesia->id }}" @selected(($filtros['iglesia_id'] ?? null) == $iglesia->id)>{{ $iglesia->nombre }}{{ $iglesia->localidad ? ' · '.$iglesia->localidad : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                @endunless
                <div>
                    <label for="membresia-categoria" class="form-label">Categoría</label>
                    <select id="membresia-categoria" name="categoria" class="form-select">
                        <option value="">Todas</option>
                        <option value="miembro_pleno" @selected(($filtros['categoria'] ?? '') === 'miembro_pleno')>Miembros plenos</option>
                        <option value="miembro_preparatorio" @selected(($filtros['categoria'] ?? '') === 'miembro_preparatorio')>Preparatorios</option>
                        <option value="simpatizante" @selected(($filtros['categoria'] ?? '') === 'simpatizante')>Simpatizantes</option>
                        <option value="nino" @selected(($filtros['categoria'] ?? '') === 'nino')>Niños/as</option>
                    </select>
                </div>
                <div>
                    <label for="membresia-estado" class="form-label">Estado</label>
                    <select id="membresia-estado" name="estado" class="form-select">
                        <option value="">Todos</option>
                        <option value="activo" @selected(($filtros['estado'] ?? '') === 'activo')>Activo</option>
                        <option value="inactivo" @selected(($filtros['estado'] ?? '') === 'inactivo')>Inactivo</option>
                        <option value="transferido" @selected(($filtros['estado'] ?? '') === 'transferido')>Transferido</option>
                        <option value="fallecido" @selected(($filtros['estado'] ?? '') === 'fallecido')>Fallecido</option>
                    </select>
                </div>
                <div class="registro-membresia-acciones">
                    <button type="submit" class="btn btn-sigem">
                        <i class="bi bi-search me-1" aria-hidden="true"></i> Filtrar
                    </button>
                    @if($filtros)
                        <a class="btn btn-outline-secondary" href="{{ route('membresia.index') }}">Limpiar</a>
                    @endif
                </div>
            </form>
        </div>
    </section>

    <section class="card" aria-labelledby="titulo-listado">
        <div class="card-header registro-membresia-cabecera">
            <div>
                <h2 id="titulo-listado" class="h6 fw-bold mb-1">Listado de miembros</h2>
                @if($miembros->count())
                    <p class="registro-membresia-resumen mb-0">Mostrando {{ $miembros->firstItem() }}–{{ $miembros->lastItem() }} de {{ $miembros->total() }} registros</p>
                @else
                    <p class="registro-membresia-resumen mb-0">{{ $miembros->total() }} registros</p>
                @endif
            </div>
            <div class="registro-membresia-acciones">
                <a href="{{ route('membresia.exportar', ['formato' => 'xlsx'] + $filtros) }}" class="btn btn-outline-success" title="Descargar todos los resultados filtrados en Excel">
                    <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i> Excel
                </a>
                <a href="{{ route('membresia.exportar', ['formato' => 'pdf'] + $filtros) }}" class="btn btn-outline-danger" title="Descargar todos los resultados filtrados en PDF">
                    <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> PDF
                </a>
                <a href="{{ route('membresia.exportar', ['formato' => 'imprimir'] + $filtros) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener" title="Abrir la impresión de todos los resultados filtrados">
                    <i class="bi bi-printer me-1" aria-hidden="true"></i> Imprimir
                </a>
                @if($puedeRegistrar)
                    <a href="{{ route('membresia.create') }}" class="btn btn-sigem">
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Nuevo miembro
                    </a>
                @endif
            </div>
        </div>
        <div class="table-responsive">
            <table class="table registro-membresia-tabla mb-0" role="table" aria-labelledby="titulo-listado">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col" class="registro-membresia-numero">N.º</th>
                        <th role="columnheader" scope="col">Nombre completo</th>
                        <th role="columnheader" scope="col">CI</th>
                        <th role="columnheader" scope="col">Iglesia</th>
                        <th role="columnheader" scope="col">Circuito</th>
                        <th role="columnheader" scope="col">Categoría</th>
                        <th role="columnheader" scope="col">Estado</th>
                        <th role="columnheader" scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @forelse($miembros as $miembro)
                        <tr role="row" class="registro-membresia-miembro">
                            <td role="cell" class="registro-membresia-numero">{{ $miembros->firstItem() + $loop->index }}</td>
                            <td role="cell" class="registro-membresia-nombre">
                                <a href="{{ route('membresia.show', $miembro) }}">{{ $miembro->nombre_completo }}</a>
                            </td>
                            <td role="cell">
                                <span class="registro-membresia-etiqueta" aria-hidden="true">CI</span>
                                {{ $miembro->ci ?? '—' }}
                            </td>
                            <td role="cell">
                                <span class="registro-membresia-etiqueta" aria-hidden="true">Iglesia</span>
                                {{ $miembro->iglesia?->nombre ?? '—' }}
                            </td>
                            <td role="cell">
                                <span class="registro-membresia-etiqueta" aria-hidden="true">Circuito</span>
                                {{ $miembro->iglesia?->circuito?->nombre ?? '—' }}
                            </td>
                            <td role="cell">
                                <span class="registro-membresia-etiqueta" aria-hidden="true">Categoría</span>
                                {{ $miembro->categoria_display }}
                            </td>
                            <td role="cell">
                                <span class="registro-membresia-etiqueta" aria-hidden="true">Estado</span>
                                <span class="badge-status badge-{{ $miembro->estado }}">{{ ucfirst($miembro->estado) }}</span>
                            </td>
                            <td role="cell" class="registro-membresia-acciones-fila">
                                <div class="registro-membresia-acciones">
                                    <a href="{{ route('membresia.show', $miembro) }}" class="btn btn-sm btn-outline-secondary" title="Ver detalle" aria-label="Ver detalle de {{ $miembro->nombre_completo }}">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </a>
                                    @if($miembro->iglesia && auth()->user()->puedeRegistrarIglesia($miembro->iglesia))
                                        <a href="{{ route('membresia.edit', $miembro) }}" class="btn btn-sm btn-outline-primary" title="Editar" aria-label="Editar a {{ $miembro->nombre_completo }}">
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </a>
                                        <form method="POST" action="{{ route('membresia.destroy', $miembro) }}" onsubmit="return confirm('¿Confirma que desea dar de baja a este miembro?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Registrar baja institucional" aria-label="Registrar baja de {{ $miembro->nombre_completo }}">
                                                <i class="bi bi-person-dash" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr role="row">
                            <td role="cell" colspan="8" class="text-center text-muted py-4">
                                {{ $filtros ? 'No se encontraron miembros con los filtros seleccionados.' : 'No hay miembros registrados en tu ámbito.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($miembros->hasPages())
            <div class="card-footer bg-white border-0 py-3">
                {{ $miembros->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
