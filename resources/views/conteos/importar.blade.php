@extends('layouts.app')
@section('title', 'Importar históricos')
@section('page_title', 'Importación de históricos autorizados')
@section('content')
<div class="card"><div class="card-body"><p>La plantilla contiene identificadores y periodos, sin cantidades de ejemplo. Completa únicamente los registros recuperados y revisados. No completes ausencias con cero.</p><a class="btn btn-outline-primary mb-4" href="{{ route('conteos.plantilla') }}">Descargar plantilla vacía CSV</a>
@if(app()->isLocal())
<a class="btn btn-outline-secondary mb-4" href="{{ route('prediccion.index') }}#prueba-csv">Probar Holt con un CSV sintético</a>
@endif
<form method="POST" action="{{ route('conteos.procesar-importar') }}" enctype="multipart/form-data">@csrf
<label class="form-label" for="archivo_csv">Archivo CSV</label><input class="form-control mb-3" id="archivo_csv" name="archivo_csv" type="file" accept=".csv,.txt" required>
<label class="form-label" for="fuente_datos">Fuente institucional autorizada</label><input class="form-control mb-3" id="fuente_datos" name="fuente_datos" maxlength="150" value="{{ old('fuente_datos') }}" required>
<label class="form-label" for="version_datos">Versión de los registros</label><input class="form-control mb-3" id="version_datos" name="version_datos" maxlength="80" value="{{ old('version_datos') }}" required>
<label class="form-label" for="observaciones_calidad">Observaciones de revisión</label><textarea class="form-control mb-3" id="observaciones_calidad" name="observaciones_calidad" maxlength="500">{{ old('observaciones_calidad') }}</textarea>
<div class="form-check mb-3"><input id="confirmacion_origen" class="form-check-input" type="checkbox" name="confirmacion_origen" value="1" required><label for="confirmacion_origen" class="form-check-label">Confirmo que los conteos son institucionales, fueron revisados y no contienen cantidades inventadas o datos de prueba.</label></div>
<div class="form-check mb-3"><input id="reemplazar_existentes" class="form-check-input" type="checkbox" name="reemplazar_existentes" value="1"><label for="reemplazar_existentes" class="form-check-label">Actualizar borradores institucionales coincidentes conservando su revisión anterior. Los cortes reales validados o cerrados no se reemplazan.</label></div>
<div class="form-check mb-3"><input id="reemplazar_sinteticos" class="form-check-input" type="checkbox" name="reemplazar_sinteticos" value="1"><label for="reemplazar_sinteticos" class="form-check-label">Sustituir los datos sintéticos coincidentes por estos registros institucionales autorizados. Se conserva la versión anterior y el motivo de la sustitución en la auditoría.</label></div>
<p>Las filas deben contener estado validado o cerrado y una fecha del periodo indicado. La confirmación institucional las incorpora como validadas y registra responsable, fecha, archivo y huella digital. Un error cancela la importación completa.</p><button class="btn btn-sigem">Importar registros revisados</button></form></div></div>
@endsection
