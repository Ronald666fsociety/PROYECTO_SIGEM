@extends('layouts.app')

@section('title', 'Revisiones del corte mensual')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">Revisiones del corte mensual</h1>
            <p class="text-muted mb-0">{{ $conteo->iglesia?->nombre }} · {{ $conteo->periodo }}</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('conteos.index') }}">Volver a cortes mensuales</a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Fecha y responsable</th>
                        <th scope="col">Motivo</th>
                        <th scope="col">Estado anterior</th>
                        <th scope="col">Estado registrado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($revisiones as $revision)
                        <tr>
                            <td>
                                <div>{{ $revision['fecha'] }}</div>
                                <small class="text-muted">{{ $revision['responsable'] ?? 'Responsable no disponible' }}</small>
                            </td>
                            <td>{{ $revision['motivo'] }}</td>
                            @foreach (['anterior', 'nuevo'] as $momento)
                                @php($datos = $revision[$momento])
                                <td>
                                    @if ($datos)
                                        <div class="fw-semibold">{{ ucfirst($datos['estado'] ?? 'Sin estado') }}</div>
                                        <div>Miembros registrados: {{ $datos['total_activos'] ?? 'Sin dato' }}</div>
                                        <small class="text-muted">{{ $datos['fuente_datos'] ?? 'Fuente no registrada' }}</small>
                                    @else
                                        <span class="text-muted">Sin registro previo</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Este corte todavía no tiene revisiones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($revisiones->hasPages())
            <div class="card-footer">{{ $revisiones->links() }}</div>
        @endif
    </div>
@endsection
