@extends('layouts.app')

@section('title', $iglesia->nombre)
@section('page_title', 'Ficha de la iglesia')

@section('content')
<div class="territorio">
    <div class="territorio-toolbar">
        <a href="{{ route('iglesias.index') }}" class="territorio-action">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a iglesias
        </a>
        @if(Auth::user()->hasAccesoDistrito())
            <a href="{{ route('iglesias.edit', $iglesia) }}" class="territorio-action territorio-action-primary">
                <i class="bi bi-pencil" aria-hidden="true"></i> Editar iglesia
            </a>
        @endif
    </div>

    <section class="territorio-card territorio-profile" aria-labelledby="nombre-iglesia">
        <header class="territorio-card-heading">
            <span class="territorio-icon" aria-hidden="true"><i class="bi bi-building"></i></span>
            <div>
                <h2 id="nombre-iglesia">{{ $iglesia->nombre }}</h2>
                <p>{{ $iglesia->circuito?->nombre ?? 'Sin circuito asignado' }} <span aria-hidden="true">·</span> {{ $iglesia->codigo }}</p>
            </div>
            <span class="territorio-status" data-estado="{{ $iglesia->estado }}">{{ ucfirst($iglesia->estado) }}</span>
        </header>

        <dl class="territorio-card-stats territorio-profile-data">
            <div><dt>Miembros activos en el padrón</dt><dd>{{ $miembrosActivos }}</dd></div>
            <div><dt>Pastor local</dt><dd>{{ $iglesia->pastor_nombre ?: 'Sin designar' }}</dd></div>
            <div><dt>Localidad</dt><dd>{{ $iglesia->localidad ?: 'Sin registrar' }}</dd></div>
            <div>
                <dt>Fecha de fundación</dt>
                <dd>
                    @if($iglesia->fecha_fundacion)
                        <time datetime="{{ $iglesia->fecha_fundacion->toDateString() }}">{{ $iglesia->fecha_fundacion->format('d/m/Y') }}</time>
                    @else
                        Sin registrar
                    @endif
                </dd>
            </div>
        </dl>

        <div class="territorio-profile-actions">
            <a href="{{ route('membresia.index', ['iglesia_id' => $iglesia->id, 'estado' => 'activo']) }}" class="territorio-action">
                <i class="bi bi-people" aria-hidden="true"></i> Ver padrón activo
            </a>
            @if(Auth::user()->hasAccesoDistrito())
                <a href="{{ route('usuarios.create') }}" class="territorio-action">
                    <i class="bi bi-person-gear" aria-hidden="true"></i> Designar pastor
                </a>
            @endif
        </div>
    </section>

    <div class="territorio-detail-grid">
        <section class="territorio-card territorio-detail" aria-labelledby="categorias-iglesia">
            <h2 id="categorias-iglesia"><i class="bi bi-people" aria-hidden="true"></i> Padrón activo por categoría</h2>
            @if($miembrosPorCategoria->isEmpty())
                <p class="territorio-message">Esta iglesia aún no tiene miembros activos en el padrón.</p>
            @else
                <table class="territorio-table" aria-labelledby="categorias-iglesia">
                    <thead><tr><th scope="col">Categoría</th><th scope="col">Miembros</th></tr></thead>
                    <tbody>
                        @foreach($miembrosPorCategoria as $categoria)
                            <tr><th scope="row">{{ ucfirst(str_replace('_', ' ', $categoria->categoria)) }}</th><td>{{ $categoria->total }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="territorio-card territorio-detail" aria-labelledby="cortes-iglesia">
            <h2 id="cortes-iglesia"><i class="bi bi-graph-up" aria-hidden="true"></i> {{ config('sigem.demo_mode') ? 'Cortes mensuales de demostración' : 'Cortes mensuales validados' }}</h2>
            @if($conteos->isEmpty())
                <p class="territorio-message">{{ config('sigem.demo_mode') ? 'Todavía no hay cortes de prueba para esta iglesia.' : 'Todavía no hay cortes institucionales validados para esta iglesia.' }}</p>
            @else
                <p class="territorio-note">{{ config('sigem.demo_mode') ? 'Últimos cortes sintéticos de ejemplo (hasta 12).' : 'Últimos cortes de membresía institucional validados (hasta 12).' }}</p>
                <div id="grafico-iglesia" class="territorio-chart" hidden>
                    <canvas id="chartIglesia" role="img" aria-label="Evolución de la membresía registrada en los cortes mensuales. La tabla siguiente contiene los valores."></canvas>
                </div>
                <details id="datos-cortes-iglesia" class="territorio-data-details" open>
                    <summary>Ver datos de los cortes</summary>
                    <table class="territorio-table" aria-labelledby="cortes-iglesia">
                        <thead><tr><th scope="col">Periodo</th><th scope="col">Miembros</th></tr></thead>
                        <tbody>
                            @foreach($conteos as $conteo)
                                <tr><th scope="row">{{ $conteo->periodo }}</th><td>{{ $conteo->total_activos }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
        </section>
    </div>
</div>
@endsection

@if($conteos->isNotEmpty())
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Chart !== 'function') {
                    return;
                }

                document.getElementById('grafico-iglesia').hidden = false;
                new Chart(document.getElementById('chartIglesia'), {
                    type: 'line',
                    data: {
                        labels: @js($conteos->pluck('periodo')),
                        datasets: [{
                            label: 'Miembros registrados',
                            data: @js($conteos->pluck('total_activos')),
                            borderColor: '#1d557c',
                            backgroundColor: '#e3eff7',
                            borderWidth: 2,
                            pointRadius: 4,
                            fill: true,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                    },
                });
                document.getElementById('datos-cortes-iglesia').open = false;
            });
        </script>
    @endpush
@endif
