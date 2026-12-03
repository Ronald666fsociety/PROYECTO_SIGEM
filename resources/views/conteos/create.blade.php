@extends('layouts.app')
@section('title', 'Registrar corte mensual')
@section('page_title', 'Registrar borrador de membresía')
@section('content')
<div class="card"><div class="card-body"><p>Registra el número de miembros del periodo según el criterio institucional. La asistencia se registra por separado. El corte queda pendiente de validación.</p>
<form method="POST" action="{{ route('conteos.store') }}">@csrf
<div class="row g-3">
<div class="col-md-6"><label for="iglesia_id">Iglesia</label><select id="iglesia_id" name="iglesia_id" class="form-select" required>@foreach($iglesias as $iglesia)<option value="{{ $iglesia->id }}" @selected(old('iglesia_id') == $iglesia->id)>{{ $iglesia->nombre }}</option>@endforeach</select></div>
<div class="col-md-3"><label for="anio">Año</label><input id="anio" name="anio" type="number" class="form-control" required min="2000" max="2050" value="{{ old('anio', $anioActual) }}"></div>
<div class="col-md-3"><label for="mes">Mes</label><input id="mes" name="mes" type="number" class="form-control" required min="1" max="12" value="{{ old('mes', $mesActual) }}"></div>
<div class="col-md-6"><label for="total_activos">Miembros registrados</label><input id="total_activos" name="total_activos" type="number" class="form-control" required min="0" value="{{ old('total_activos') }}"></div>
<div class="col-md-6"><label for="fecha_corte">Fecha de corte</label><input id="fecha_corte" name="fecha_corte" type="date" class="form-control" value="{{ old('fecha_corte') }}"><small>Debe pertenecer al mes informado; si se omite, se usa su cierre o la fecha actual para el mes en curso.</small></div>
<div class="col-md-6"><label for="es_sintetico">Tipo de datos</label><select id="es_sintetico" name="es_sintetico" class="form-select"><option value="1" @selected(old('es_sintetico', '1') === '1')>Prueba funcional</option><option value="0" @selected(old('es_sintetico') === '0')>Registro institucional real</option></select></div>
<div class="col-md-6"><label for="fuente_datos">Documento o fuente institucional</label><input id="fuente_datos" name="fuente_datos" class="form-control" maxlength="150" value="{{ old('fuente_datos') }}"><small>Obligatorio si el corte corresponde a datos reales.</small></div>
<div class="col-12"><label for="version_datos">Versión o identificación del corte</label><input id="version_datos" name="version_datos" class="form-control" maxlength="80" value="{{ old('version_datos') }}"></div>
</div><div class="mt-4 d-flex gap-2"><button class="btn btn-sigem">Guardar borrador</button><a href="{{ route('conteos.index') }}" class="btn btn-outline-secondary">Volver</a></div></form></div></div>
@endsection
