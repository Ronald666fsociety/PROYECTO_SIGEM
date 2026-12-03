@extends('layouts.app')
@section('title', 'Registrar asistencia')
@section('page_title', 'Registrar asistencia mensual')
@section('content')
<div class="row justify-content-center"><div class="col-lg-8"><div class="card"><div class="card-body">
    <p>Registre la suma de asistencias y el número de reuniones del mes. Se mantiene separada del conteo de miembros registrados.</p>
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('asistencias.store') }}">@csrf
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="iglesia_id">Iglesia</label><select id="iglesia_id" name="iglesia_id" class="form-select" required>@foreach($iglesias as $iglesia)<option value="{{ $iglesia->id }}" @selected((int) old('iglesia_id') === $iglesia->id)>{{ $iglesia->nombre }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="anio">Año</label><input id="anio" name="anio" type="number" min="2000" max="2050" class="form-control" value="{{ old('anio', date('Y')) }}" required></div>
            <div class="col-md-3"><label class="form-label" for="mes">Mes</label><input id="mes" name="mes" type="number" min="1" max="12" class="form-control" value="{{ old('mes', date('n')) }}" required></div>
            <div class="col-md-6"><label class="form-label" for="total_asistencias">Total de asistencias del mes</label><input id="total_asistencias" name="total_asistencias" type="number" min="0" class="form-control" value="{{ old('total_asistencias') }}" required></div>
            <div class="col-md-6"><label class="form-label" for="numero_reuniones">Número de reuniones incluidas</label><input id="numero_reuniones" name="numero_reuniones" type="number" min="0" max="31" class="form-control" value="{{ old('numero_reuniones') }}" required></div>
            <div class="col-12"><label class="form-label" for="es_sintetico">Procedencia</label><select id="es_sintetico" name="es_sintetico" class="form-select"><option value="1" @selected(old('es_sintetico', '1') === '1')>Dato de prueba funcional</option><option value="0" @selected(old('es_sintetico') === '0')>Registro institucional real</option></select></div>
            <div class="col-12"><label class="form-label" for="fuente_datos">Fuente del registro real</label><input id="fuente_datos" name="fuente_datos" class="form-control" maxlength="150" value="{{ old('fuente_datos') }}"><small class="text-muted">Obligatoria para información institucional real.</small></div>
        </div>
        <div class="d-flex gap-2 justify-content-end mt-4"><a href="{{ route('asistencias.index') }}" class="btn btn-outline-secondary">Cancelar</a><button class="btn btn-sigem">Guardar asistencia</button></div>
    </form>
</div></div></div></div>
@endsection
