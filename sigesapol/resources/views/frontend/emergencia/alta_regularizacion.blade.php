@extends('frontend.layouts.master2')
@section('content')
<div class="container-fluid">
    <div class="panel panel-primary" style="max-width:640px;margin:15px auto">
        <div class="panel-heading">Registrar alta de regularización</div>
        <div class="panel-body">
            <p><strong>Paciente:</strong> {{ $item['paciente'] }}</p>
            <p><strong>Inicio de atención:</strong> {{ $item['fecha_atencion'] }}</p>
            <p><strong>Último registro:</strong> {{ $item['ultimo_registro'] }} (hace {{ $item['horas'] }} h)</p>
            <form method="post" action="{{ url('/emergencia/alta_regularizacion/'.$item['id']) }}">
                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                <div class="form-group">
                    <label>Fecha y hora reales del alta</label>
                    <div class="form-inline">
                        <input type="text" name="fecha" class="form-control" placeholder="DD-MM-AAAA" value="{{ old('fecha') }}" required>
                        <input type="text" name="hora" class="form-control" placeholder="HH:MM" value="{{ old('hora') }}" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Motivo de la regularización (obligatorio)</label>
                    <textarea name="motivo" class="form-control" maxlength="500" required>{{ old('motivo') }}</textarea>
                </div>
                <p>La estancia se calculará con la fecha real y se marcará como "Alta de regularización" para Auditoría.</p>
                <button type="submit" class="btn btn-primary">Guardar alta</button>
                <a href="{{ url('/all_pacientes_evaluaciones_by_emergencia') }}" class="btn btn-default">Cancelar</a>
            </form>
        </div>
    </div>
</div>
@endsection
