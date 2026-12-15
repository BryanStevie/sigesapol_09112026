@extends('frontend.layouts.master2')
@section('content')
<div class="container-fluid">
    <div class="panel panel-primary">
        <div class="panel-heading">Autorizar desbloqueo de registro - Emergencia</div>
        <div class="panel-body">
            <table class="table table-bordered">
                <thead>
                    <tr><th>Solicitado</th><th>Solicitado por</th><th>Paciente</th><th>Último registro</th><th>Motivo de la solicitud</th><th>Autorización</th></tr>
                </thead>
                <tbody>
                @forelse($solicitudes as $s)
                    <?php $item = app('App\UseCases\ControlEmergencia\ObtenerSeguimientoEmergenciaUseCase')->porIds(Auth::user()->id_establecimiento, array($s->id_emergencia)); ?>
                    <tr>
                        <td>{{ $s->fecha_solicitud }}</td>
                        <td>{{ $s->solicitante }}</td>
                        <td>{{ count($item) ? $item[0]['paciente'].' (Prioridad '.$item[0]['id_prioridad'].')' : 'Ya no está en atención' }}</td>
                        <td>{{ count($item) ? $item[0]['ultimo_registro'].' (hace '.$item[0]['horas'].' h)' : '-' }}</td>
                        <td>{{ $s->motivo_solicitud }}</td>
                        <td>
                            @if($puedeAutorizar && count($item))
                                <form method="post" action="{{ url('/emergencia/desbloqueo/autorizar') }}" class="form-inline">
                                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    <input type="hidden" name="id" value="{{ $s->id }}">
                                    <input type="text" name="motivo" class="form-control input-sm" maxlength="500" placeholder="Motivo (obligatorio)" required>
                                    <button type="submit" class="btn btn-primary btn-sm">Autorizar</button>
                                </form>
                                <small>Vigencia: {{ config('control_emergencia.vigencia_desbloqueo_horas') }} horas, o hasta que se guarde una evaluación.</small>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No hay solicitudes pendientes.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
