@extends('layouts.app')

@section('title', 'Resultado predictivo')
@section('page_title', 'Evaluación temporal y pronóstico Holt')

@section('content')
@php
    $validacion = $prediccion->resultados_validacion ?? [];
    $protocolo = $validacion['protocolo'] ?? [];
    $resumenFinal = collect($validacion['resumen_comprobacion_final'] ?? []);
    if ($resumenFinal->isEmpty()) {
        $resumenFinal = collect([
            ['metodo' => 'holt', 'nombre_metodo' => 'Holt lineal', 'mae' => $prediccion->mae, 'rmse' => $prediccion->rmse],
            ['metodo' => 'ultimo_valor', 'nombre_metodo' => 'Último valor observado', 'mae' => $prediccion->mae_linea_base, 'rmse' => $prediccion->rmse_linea_base],
            ['metodo' => 'suavizamiento_simple', 'nombre_metodo' => 'Suavizamiento exponencial simple', 'mae' => $prediccion->mae_suavizamiento_simple, 'rmse' => $prediccion->rmse_suavizamiento_simple],
            ['metodo' => 'regresion_lineal', 'nombre_metodo' => 'Regresión lineal temporal', 'mae' => $prediccion->mae_regresion_lineal, 'rmse' => $prediccion->rmse_regresion_lineal],
        ])->filter(fn ($fila) => $fila['mae'] !== null);
    }
    $metodosGrafica = $datosGrafica['metodos'];
    $metodoInicial = isset($metodosGrafica['holt']) ? 'holt' : array_key_first($metodosGrafica);
    $nombreInicial = $resumenFinal->firstWhere('metodo', $metodoInicial)['nombre_metodo'] ?? 'Holt lineal';
    $esPrueba = $prediccion->modo_datos === 'prueba_funcional';
    $colorEstado = $esPrueba ? '#d97706' : '#1a3a5c';
    $fondoEstado = $esPrueba ? '#fef3c7' : '#e2e8f0';
    $iconoEstado = $esPrueba ? 'beaker-fill' : 'clipboard-data-fill';
@endphp

<div class="d-flex align-items-center justify-content-between mb-4">
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('prediccion.index') }}" class="btn btn-sigem-outline btn-sm"><i class="bi bi-arrow-left me-1"></i> Volver</a>
        <span class="text-muted" style="font-size:.85rem;">Evaluación del {{ $prediccion->created_at->format('d/m/Y H:i') }}</span>
    </div>
    <button onclick="window.print()" class="btn btn-sigem-outline btn-sm"><i class="bi bi-printer me-1"></i> Imprimir</button>
</div>

<div class="card mb-4" style="border-left:4px solid {{ $colorEstado }};">
    <div class="card-body d-flex align-items-start gap-3">
        <div class="d-flex align-items-center justify-content-center flex-shrink-0" style="width:52px;height:52px;border-radius:12px;background:{{ $fondoEstado }};color:{{ $colorEstado }};">
            <i class="bi bi-{{ $iconoEstado }} fs-4"></i>
        </div>
        <div>
            <h5 class="fw-bold mb-1">{{ $prediccion->estado_evaluacion_display }}</h5>
            <p class="text-muted mb-0" style="font-size:.85rem;">
                @if($esPrueba)
                    Resultado generado con datos sintéticos para verificar el funcionamiento de la plataforma. La precisión debe evaluarse con históricos reales, continuos y autorizados de las iglesias.
                @else
                    {{ $prediccion->observaciones }}
                @endif
            </p>
        </div>
    </div>
</div>

@foreach(($validacion['advertencias'] ?? []) as $advertencia)
    <div class="alert alert-warning" role="alert">{{ $advertencia }}</div>
@endforeach

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-bar-chart-fill text-primary"></i> Comparación de métodos en {{ $protocolo['meses_comprobacion_final'] ?? 'los' }} meses reservados</div>
    <div class="card-body">
        <p class="text-muted" style="font-size:.82rem;">
            Los cuatro métodos reciben la misma información y se comparan sobre los mismos horizontes. Un Error Absoluto Medio menor representa menor magnitud promedio de error; la Raíz del Error Cuadrático Medio asigna mayor peso a los errores grandes. Ambas medidas se expresan en miembros registrados.
        </p>
        @if($metodoInicial !== null)
            <p class="small text-muted" id="ayudaMetodos">Selecciona un método para ver su gráfica.</p>
        @endif
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Método</th><th>Función en el estudio</th><th>Error Absoluto Medio</th><th>Raíz del Error Cuadrático Medio</th><th>Resultado</th></tr></thead>
                <tbody>
                    @foreach($resumenFinal as $metodo)
                    <tr @class(['table-success' => $metodo['metodo'] === $prediccion->mejor_metodo, 'forecast-method-row' => isset($metodosGrafica[$metodo['metodo']])])>
                        <td>
                            @if(isset($metodosGrafica[$metodo['metodo']]))
                                <button type="button" class="btn btn-link btn-sm py-1 px-0 w-100 text-start text-decoration-none fw-semibold"
                                    data-metodo-grafica="{{ $metodo['metodo'] }}" aria-controls="panelGraficaPronostico"
                                    aria-describedby="ayudaMetodos" aria-pressed="{{ $metodo['metodo'] === $metodoInicial ? 'true' : 'false' }}">
                                    <span data-nombre-metodo>{{ $metodo['nombre_metodo'] }}</span>
                                    <span @class(['badge text-bg-primary ms-1', 'd-none' => $metodo['metodo'] !== $metodoInicial]) data-indicador-grafica aria-hidden="true">En gráfica</span>
                                </button>
                            @else
                                <span class="fw-semibold">{{ $metodo['nombre_metodo'] }}</span>
                                <small class="text-muted d-block">Gráfica no disponible en esta evaluación</small>
                            @endif
                        </td>
                        <td>
                            @if($metodo['metodo'] === 'holt')
                                Aporte predictivo integrado en la plataforma
                            @else
                                Método de comparación
                            @endif
                        </td>
                        <td>{{ number_format((float) $metodo['mae'], 2) }}</td>
                        <td>{{ number_format((float) $metodo['rmse'], 2) }}</td>
                        <td>
                            @if($metodo['metodo'] === $prediccion->mejor_metodo)
                                <span class="badge bg-success">Menor error absoluto medio final</span>
                            @else
                                <span class="text-muted">Comparado</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="alert alert-light border mt-3 mb-0" style="font-size:.8rem;">
            <strong>Interpretación:</strong> Se informa el desempeño observado sin presuponer la superioridad de Holt. Que otro método obtenga menor error no determina por sí solo la inviabilidad de la plataforma ni del registro institucional.
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3 col-6"><div class="pred-metric"><div class="pred-metric-value text-primary">{{ number_format((float) $prediccion->mae, 2) }}</div><div class="pred-metric-label">Error Absoluto Medio de Holt</div></div></div>
    <div class="col-md-3 col-6"><div class="pred-metric"><div class="pred-metric-value text-primary">{{ number_format((float) $prediccion->rmse, 2) }}</div><div class="pred-metric-label">Raíz del Error Cuadrático Medio de Holt</div></div></div>
    <div class="col-md-3 col-6"><div class="pred-metric"><div class="pred-metric-value text-primary">{{ $protocolo['numero_origenes_desarrollo'] ?? $prediccion->ventanas_evaluadas }}</div><div class="pred-metric-label">Orígenes expansivos</div></div></div>
    <div class="col-md-3 col-6"><div class="pred-metric"><div class="pred-metric-value text-primary">{{ $protocolo['meses_comprobacion_final'] ?? 'No registrado' }}</div><div class="pred-metric-label">Meses reservados</div></div></div>
</div>

<div class="card mb-4" id="panelGraficaPronostico">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-graph-up-arrow text-primary" aria-hidden="true"></i> <span id="tituloGraficaPronostico" aria-live="polite">{{ $metodoInicial !== null ? 'Pronóstico de membresía · '.$nombreInicial : 'Gráfica de membresía' }}</span></span>
        @if($metodoInicial !== null)
            <span class="badge bg-light text-dark border" id="alcanceGraficaPronostico"></span>
        @endif
    </div>
    <div class="card-body">
        @if($metodoInicial !== null)
            <div style="height:380px;" id="contenedorGraficaPronostico">
                <canvas id="chartForecast" role="img" aria-labelledby="tituloGraficaPronostico" aria-describedby="detalleGraficaPronostico"></canvas>
            </div>
            <p class="text-muted mt-2 mb-0 small" id="detalleGraficaPronostico"></p>
        @else
            <p class="text-muted mb-0">Esta evaluación no conserva estimaciones para graficar.</p>
        @endif
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-table text-primary"></i> Pronóstico final de Holt</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th>Mes</th><th>Estimación</th><th>Cambio absoluto</th><th>Cambio porcentual</th></tr></thead>
                        <tbody>
                            @foreach($prediccion->valores as $valor)
                            <tr>
                                <td class="fw-bold">{{ $valor->periodo }}</td>
                                <td class="fw-bold text-primary">{{ number_format((float) $valor->valor_predicho, 2) }}</td>
                                <td>{{ (float) $valor->crecimiento_absoluto >= 0 ? '+' : '' }}{{ number_format((float) $valor->crecimiento_absoluto, 2) }}</td>
                                <td>
                                    @if($valor->crecimiento_porcentual !== null)
                                        {{ (float) $valor->crecimiento_porcentual >= 0 ? '+' : '' }}{{ number_format((float) $valor->crecimiento_porcentual, 2) }}%
                                    @else
                                        No calculable
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-range text-primary"></i> Trazabilidad del protocolo</div>
            <div class="card-body">
                <table class="table table-sm mb-3">
                    <tr><td class="text-muted">Unidad de análisis</td><td>Total mensual distrital</td></tr>
                    <tr><td class="text-muted">Meses disponibles</td><td>{{ $protocolo['meses_totales'] ?? $prediccion->meses_entrenamiento }}</td></tr>
                    <tr><td class="text-muted">Desarrollo</td><td>{{ $protocolo['meses_desarrollo'] ?? 'No registrado' }} meses</td></tr>
                    <tr><td class="text-muted">Comprobación final</td><td>{{ $protocolo['meses_comprobacion_final'] ?? 'No registrado' }} meses</td></tr>
                    <tr><td class="text-muted">Horizontes evaluados</td><td>1 a {{ $protocolo['horizonte_por_origen'] ?? $prediccion->horizonte_meses }} meses</td></tr>
                    <tr><td class="text-muted">Corte de datos</td><td>{{ $prediccion->fecha_corte_datos?->format('m/Y') ?? 'No registrado' }}</td></tr>
                    <tr><td class="text-muted">Nivel α</td><td>{{ $prediccion->alpha ?? 'Optimizado' }}</td></tr>
                    <tr><td class="text-muted">Tendencia β</td><td>{{ $prediccion->beta ?? 'Optimizado' }}</td></tr>
                </table>
                <div class="p-3 bg-light rounded text-muted" style="font-size:.76rem;">
                    Los parámetros se ajustan dentro de cada ventana con meses anteriores. Los meses de comprobación quedan separados del desarrollo. La política operativa y la cantidad de orígenes delimitan el alcance de esta evaluación.
                </div>
                <div class="mt-3 text-muted" style="font-size:.76rem;overflow-wrap:anywhere;">Versión de la serie: {{ $validacion['trazabilidad']['version_serie_sha256'] ?? 'No conservada en esta ejecución anterior' }}</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .forecast-method-row { cursor: pointer; }
</style>
@endpush

@if($metodoInicial !== null)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const {historico, metodos} = {{ Illuminate\Support\Js::from($datosGrafica) }};
    const metodoInicial = {{ Illuminate\Support\Js::from($metodoInicial) }};
    const nombreInicial = {{ Illuminate\Support\Js::from($nombreInicial) }};
    const botones = Array.from(document.querySelectorAll('[data-metodo-grafica]'));
    const titulo = document.getElementById('tituloGraficaPronostico');
    const alcance = document.getElementById('alcanceGraficaPronostico');
    const detalle = document.getElementById('detalleGraficaPronostico');
    const colores = {
        holt: '#9e710a',
        ultimo_valor: '#057455',
        suavizamiento_simple: '#7144a7',
        regresion_lineal: '#bf4d24',
    };

    if (typeof Chart === 'undefined') {
        document.getElementById('contenedorGraficaPronostico').hidden = true;
        detalle.textContent = 'La gráfica no pudo cargarse. Los resultados numéricos se pueden consultar en la tabla.';
        botones.forEach(boton => { boton.disabled = true; });
        return;
    }

    let inicioPronostico = 0;
    const grafica = new Chart(document.getElementById('chartForecast'), {
        type: 'line',
        data: { labels: [], datasets: [] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'top' },
                tooltip: { filter: item => item.datasetIndex === 0 || item.dataIndex >= inicioPronostico },
            },
            scales: { x: { grid: { display: false } }, y: { grid: { color: '#f1f5f9' } } }
        }
    });

    function mostrarMetodo(id, nombre) {
        const metodo = metodos[id];
        const esFuturo = metodo.modo === 'futuro';
        const puntos = metodo.puntos;
        const observaciones = esFuturo ? historico : puntos;
        const estimaciones = puntos.map(punto => punto.valor);
        const color = colores[id] ?? colores.holt;
        const etiquetas = observaciones.map(punto => punto.periodo);
        const reales = observaciones.map(punto => esFuturo ? punto.valor : punto.real);

        if (esFuturo) {
            const enlace = historico.map((punto, indice) => indice === historico.length - 1 ? punto.valor : null);
            estimaciones.unshift(...enlace);
            puntos.forEach(punto => {
                etiquetas.push(punto.periodo);
                reales.push(null);
            });
        }

        grafica.data.labels = etiquetas;
        grafica.data.datasets = [
            { label: esFuturo ? 'Serie registrada' : 'Membresía observada', data: reales, borderColor: '#1a3a5c', backgroundColor: '#1a3a5c', borderWidth: 2.5, pointRadius: 3 },
            { label: nombre, data: estimaciones, borderColor: color, backgroundColor: color, borderWidth: 2.5, borderDash: [5, 5], pointRadius: 4 },
        ];
        inicioPronostico = esFuturo ? historico.length : 0;
        grafica.update('none');

        titulo.textContent = `${esFuturo ? 'Pronóstico de membresía' : 'Comprobación de membresía'} · ${nombre}`;
        alcance.textContent = esFuturo ? `Hasta ${puntos.length} ${puntos.length === 1 ? 'mes' : 'meses'}` : 'Meses reservados';
        detalle.textContent = esFuturo
            ? 'La línea discontinua muestra las estimaciones para los meses posteriores al último corte.'
            : 'Esta evaluación archivada conserva el pronóstico del método y la membresía observada en los meses de comprobación.';

        botones.forEach(boton => {
            const seleccionado = boton.dataset.metodoGrafica === id;
            boton.setAttribute('aria-pressed', String(seleccionado));
            boton.querySelector('[data-indicador-grafica]').classList.toggle('d-none', !seleccionado);
        });
    }

    botones.forEach(boton => {
        boton.closest('tr').addEventListener('click', () => {
            mostrarMetodo(boton.dataset.metodoGrafica, boton.querySelector('[data-nombre-metodo]').textContent.trim());
        });
    });
    mostrarMetodo(metodoInicial, nombreInicial);
});
</script>
@endpush
@endif
