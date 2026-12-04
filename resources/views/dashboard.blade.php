@extends('layouts.app')
@section('title', 'Panel principal')
@section('page_title', 'Panel principal')

@section('content')
@php
    $usuario = auth()->user();
    $modoDemo = config('sigem.demo_mode');
    $iglesiasEnAmbito = $iglesias->count();
    $iglesiasConCorte = $corte->count();
    $alcance = match (true) {
        $usuario->isLocal() => $iglesias->first()?->nombre ?? 'Iglesia local asignada',
        $usuario->isCircuito() => $usuario->circuito?->nombre ?? 'Circuito asignado',
        default => 'Distrito Kollasuyo',
    };
    $indicadores = [
        ['tinta', 'people', 'Miembros registrados', $totalActual === null ? 'Sin dato' : number_format($totalActual, 0, ',', '.'),
            $ultimoConteo?->periodo ?? 'Sin cortes validados', 'Consultar cortes', route('conteos.index')],
        ['verde', 'buildings', 'Iglesias con corte', "$iglesiasConCorte / $iglesiasEnAmbito",
            $iglesiasEnAmbito === 0 ? 'Sin iglesias activas' : 'Cobertura del último corte', 'Ver iglesias', route('iglesias.index')],
        ['ambar', 'clipboard-data', 'Borradores', number_format($borradores, 0, ',', '.'),
            number_format($pruebas, 0, ',', '.').' registros de prueba en el ámbito', 'Consultar registros', route('conteos.index')],
        ['azul', 'calendar-check', 'Asistencia mensual', number_format($asistencias, 0, ',', '.'),
            'Registros de asistencia', 'Ver asistencias', route('asistencias.index')],
    ];
    $accesos = [
        ['clipboard2-data', 'Cortes mensuales', 'Consulta los registros de membresía.', route('conteos.index')],
        ...($usuario->hasAccesoDistrito() || $usuario->isLocal()
            ? [['plus-circle', 'Registrar borrador', 'Ingresa el conteo del mes.', route('conteos.create')]]
            : []),
        ['calendar2-check', 'Asistencia mensual', 'Consulta los registros de asistencia.', route('asistencias.index')],
        ['phone', 'Acceso móvil', 'Abre la interfaz para teléfono.', url('/movil/')],
    ];
@endphp

<div class="k-dashboard">
    <header class="k-dashboard__welcome">
        <div>
            <p class="k-dashboard__scope"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i> {{ $alcance }}</p>
            <h2>Bienvenido, {{ $usuario->name }}</h2>
            <p class="k-dashboard__role">{{ $usuario->rol_display }}</p>
        </div>
        <div class="k-dashboard__snapshot">
            <span class="k-dashboard__snapshot-icon"><i class="bi bi-calendar3" aria-hidden="true"></i></span>
            <div>
                <span>{{ $modoDemo ? 'Último corte de prueba' : 'Último corte validado' }}</span>
                <strong>{{ $ultimoConteo?->periodo ?? 'Sin cortes validados' }}</strong>
            </div>
        </div>
    </header>

    <section class="k-dashboard__stats" aria-label="Indicadores de membresía y asistencia">
        @foreach($indicadores as [$color, $icono, $etiqueta, $valor, $detalle, $accion, $url])
            <article class="k-dashboard__stat k-dashboard__stat--{{ $color }}">
                <span class="k-dashboard__stat-icon"><i class="bi bi-{{ $icono }}" aria-hidden="true"></i></span>
                <h3>{{ $etiqueta }}</h3>
                <p class="k-dashboard__number">{{ $valor }}</p>
                <p class="k-dashboard__stat-detail">{{ $detalle }}</p>
                <a href="{{ $url }}" class="k-dashboard__stat-link">{{ $accion }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </article>
        @endforeach
    </section>

    <div class="k-dashboard__columns">
        <section class="k-dashboard__panel" aria-labelledby="k-dashboard-trend">
            <div class="k-dashboard__panel-header">
                <div>
                    <h3 id="k-dashboard-trend">Evolución de membresía</h3>
                    <p>{{ $modoDemo ? 'Cortes sintéticos del ámbito asignado para la demostración.' : 'Cortes reales validados del ámbito asignado.' }}</p>
                </div>
                @if($serie->isNotEmpty())
                    <div class="k-dashboard__periods" role="group" aria-label="Meses visibles en la gráfica" id="dashboardPeriods" hidden>
                        <button type="button" data-months="3" aria-pressed="false">3 meses</button>
                        <button type="button" data-months="6" aria-pressed="false">6 meses</button>
                        <button type="button" data-months="12" aria-pressed="true">12 meses</button>
                    </div>
                @endif
            </div>
            @if($serie->isNotEmpty())
                <div class="k-dashboard__chart" id="dashboardChartRegion" hidden>
                    <canvas id="dashboardSerieChart" role="img" aria-label="Gráfica mensual de miembros registrados"></canvas>
                </div>
                <p id="dashboardChartStatus" class="k-dashboard__chart-note" aria-live="polite" hidden></p>
                <p class="k-dashboard__chart-note" id="dashboardChartFallback">Consulta los valores en la tabla de cortes validados.</p>
                <p class="k-dashboard__chart-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Los meses sin corte dejan un espacio en la gráfica. Cuando la cobertura es parcial, el valor reúne únicamente las iglesias que reportaron.</p>
            @else
                <div class="k-dashboard__empty">
                    <span><i class="bi bi-bar-chart" aria-hidden="true"></i></span>
                    <p>{{ $modoDemo ? 'Aún no hay cortes sintéticos validados para graficar.' : 'Aún no hay cortes reales validados para graficar.' }}</p>
                    <a href="{{ route('conteos.index') }}">Consultar cortes mensuales <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
            @endif
        </section>

        <nav class="k-dashboard__panel k-dashboard__quick" aria-labelledby="k-dashboard-quick">
            <div class="k-dashboard__panel-header">
                <h3 id="k-dashboard-quick">Accesos rápidos</h3>
            </div>
            <ul class="k-dashboard__list">
                @foreach($accesos as [$icono, $etiqueta, $detalle, $url])
                    <li>
                        <a href="{{ $url }}">
                            <span class="k-dashboard__action-icon"><i class="bi bi-{{ $icono }}" aria-hidden="true"></i></span>
                            <span class="k-dashboard__list-text"><strong>{{ $etiqueta }}</strong><small>{{ $detalle }}</small></span>
                            <i class="bi bi-chevron-right k-dashboard__chevron" aria-hidden="true"></i>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </div>

    <div class="k-dashboard__columns">
        <section class="k-dashboard__panel" aria-labelledby="k-dashboard-cuts">
            <div class="k-dashboard__panel-header">
                <h3 id="k-dashboard-cuts">{{ $modoDemo ? 'Cortes de prueba validados' : 'Cortes validados' }}</h3>
                <a href="{{ route('conteos.index') }}" class="k-dashboard__text-link">Ver cortes <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            @if($serie->isNotEmpty())
                <div class="k-dashboard__table" tabindex="0" role="region" aria-labelledby="k-dashboard-cuts">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Periodo</th>
                                <th scope="col">Miembros</th>
                                <th scope="col">Iglesias con dato</th>
                                <th scope="col">Cobertura</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($serie->reverse() as $fila)
                                @php($porcentaje = $iglesiasEnAmbito > 0 ? (int) round($fila->cobertura * 100 / $iglesiasEnAmbito) : 0)
                                <tr>
                                    <th scope="row">{{ $fila->periodo }}</th>
                                    <td>{{ number_format($fila->total_activos, 0, ',', '.') }}</td>
                                    <td>{{ $fila->cobertura }} / {{ $iglesiasEnAmbito }}</td>
                                    <td>
                                        <div class="k-dashboard__coverage {{ $fila->cobertura < $iglesiasEnAmbito ? 'k-dashboard__coverage--partial' : '' }}">
                                            <span class="k-dashboard__meter" aria-hidden="true"><span style="width: {{ min(100, $porcentaje) }}%"></span></span>
                                            <span>{{ $porcentaje }}%</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="k-dashboard__empty k-dashboard__empty--compact">
                    <span><i class="bi bi-clipboard2" aria-hidden="true"></i></span>
                    <p>{{ $modoDemo ? 'Los cortes de demostración aparecerán aquí con su cobertura.' : 'Cuando se valide un corte real, aparecerá aquí con su cobertura.' }}</p>
                </div>
            @endif
        </section>

        <section class="k-dashboard__panel" aria-labelledby="k-dashboard-circulars">
            <div class="k-dashboard__panel-header">
                <h3 id="k-dashboard-circulars">Circulares internas</h3>
                <a href="{{ route('comunicaciones.index') }}" class="k-dashboard__text-link">Ver todas <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            @if($circulares->isEmpty())
                <div class="k-dashboard__empty k-dashboard__empty--compact">
                    <span><i class="bi bi-envelope" aria-hidden="true"></i></span>
                    <p>No hay circulares para tu ámbito.</p>
                </div>
            @else
                <ul class="k-dashboard__list k-dashboard__list--letters">
                    @foreach($circulares as $circular)
                        <li>
                            <a href="{{ route('comunicaciones.show', $circular) }}">
                                <span class="k-dashboard__action-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span>
                                <span class="k-dashboard__list-text">
                                    <strong>{{ $circular->titulo }}</strong>
                                    <small>
                                        @if($circular->fecha_envio)
                                            <time datetime="{{ $circular->fecha_envio->toIso8601String() }}">{{ $circular->fecha_envio->format('d/m/Y H:i') }}</time>
                                        @endif
                                        @if($circular->tiene_imagen)
                                            <span><i class="bi bi-paperclip" aria-hidden="true"></i> Con adjunto</span>
                                        @endif
                                    </small>
                                </span>
                                <span class="k-dashboard__tag {{ $circular->prioridad === 'urgente' ? 'k-dashboard__tag--urgent' : '' }}">{{ ucfirst($circular->prioridad) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    @if($usuario->hasAccesoDistrito())
        <section class="k-dashboard__panel k-dashboard__forecast" aria-labelledby="k-dashboard-holt">
            <span class="k-dashboard__action-icon"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
            <div>
                <h3 id="k-dashboard-holt">Pronóstico Holt</h3>
                <p>{{ $prediccion?->estado_evaluacion_display ?? 'Sin ejecuciones registradas' }}</p>
            </div>
            <a href="{{ route('prediccion.index') }}" class="k-dashboard__primary-link">Revisar evaluación y estimaciones <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </section>
    @endif
</div>
@endsection

@push('scripts')
@if($serie->isNotEmpty())
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof Chart !== 'function') return;

            const cuts = {{ Illuminate\Support\Js::from($serie->map(fn ($fila) => [
                'mes' => ((int) $fila->anio * 12) + (int) $fila->mes - 1,
                'total' => (int) $fila->total_activos,
                'cobertura' => (int) $fila->cobertura,
            ])->values()) }};
            const churchCount = {{ $iglesiasEnAmbito }};
            const chartRegion = document.getElementById('dashboardChartRegion');
            const canvas = document.getElementById('dashboardSerieChart');
            const periods = document.getElementById('dashboardPeriods');
            const status = document.getElementById('dashboardChartStatus');
            const monthFormat = new Intl.DateTimeFormat('es-BO', { month: 'short', year: 'numeric', timeZone: 'UTC' });
            const numberFormat = new Intl.NumberFormat('es-BO');
            const cutByMonth = new Map(cuts.map(cut => [cut.mes, cut]));
            const lastMonth = cuts.at(-1).mes;
            const months = Array.from({ length: 12 }, (_, index) => {
                const month = lastMonth - 11 + index;
                return {
                    label: monthFormat.format(new Date(Date.UTC(Math.floor(month / 12), month % 12, 1))),
                    cut: cutByMonth.get(month),
                };
            });
            let visible = months;

            chartRegion.hidden = false;
            const chart = new Chart(canvas, {
                type: 'line',
                data: {
                    datasets: [{
                        label: 'Miembros registrados',
                        borderColor: '#08756e',
                        backgroundColor: 'rgba(8, 117, 110, 0.09)',
                        pointBackgroundColor: '#08756e',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 4.5,
                        pointHoverRadius: 6,
                        borderWidth: 2.5,
                        fill: true,
                        spanGaps: false,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                    interaction: { mode: 'nearest', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: item => 'Miembros registrados: ' + numberFormat.format(item.parsed.y),
                                afterLabel: item => 'Iglesias con dato: ' + visible[item.dataIndex].cut.cobertura + ' / ' + churchCount,
                            },
                        },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#4a5c71', maxRotation: 0, maxTicksLimit: 8 } },
                        y: { ticks: { color: '#4a5c71', precision: 0 }, grid: { color: '#e8eef4' } },
                    },
                },
            });

            function showMonths(count) {
                visible = months.slice(-count);
                chart.data.labels = visible.map(month => month.label);
                chart.data.datasets[0].data = visible.map(month => month.cut?.total ?? null);
                chart.update();
                for (const button of periods.querySelectorAll('button')) {
                    button.setAttribute('aria-pressed', String(Number(button.dataset.months) === count));
                }
                const totalCuts = visible.filter(month => month.cut).length;
                status.textContent = visible[0].label + ' a ' + visible.at(-1).label + ' · ' +
                    totalCuts + (totalCuts === 1 ? ' mes con corte' : ' meses con corte');
                canvas.setAttribute('aria-label', 'Gráfica mensual de miembros registrados. ' + status.textContent);
            }

            periods.addEventListener('click', event => {
                const button = event.target.closest('button[data-months]');
                if (button) showMonths(Number(button.dataset.months));
            });
            showMonths(12);
            document.getElementById('dashboardChartFallback').hidden = true;
            periods.hidden = false;
            status.hidden = false;
        });
    </script>
@endif
@endpush
