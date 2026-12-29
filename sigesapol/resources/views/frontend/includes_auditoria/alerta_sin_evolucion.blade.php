<style>
    #button_alerta_sin_evo { margin-bottom: 12px; white-space: normal; }
    #myModalPacientesEvolucionEmergencia .modal-dialog { width: 95% !important; margin: 20px auto; }
    #myModalPacientesEvolucionEmergencia .modal-body { max-height: 70vh; overflow: auto; }
    #tabla_pacientes_sin_evo td:last-child { white-space: nowrap; }
    @keyframes alertaEvolucion { 50% { background-color: #a94442; color: white; } }
    @media (prefers-reduced-motion: no-preference) {
        #button_alerta_sin_evo.con-pacientes { animation: alertaEvolucion 2s ease-in-out infinite; }
    }
</style>
<script>
$(function () {
    'use strict';
    var $modal = $('#myModalPacientesEvolucionEmergencia');
    var $boton = $('#button_alerta_sin_evo');
    var $contador = $('#label_cantidad_pacientes_sin_nueva_evo');
    var $tbody = $('#tabla_pacientes_sin_evo tbody');
    var intervalo = {{ (int) config('control_emergencia.consulta_minutos') }} * 60000;
    var cargando = false;
    var anteriores = [];

    function mensaje(texto) {
        $contador.hide();
        $boton.removeClass('con-pacientes');
        $tbody.empty().append($('<tr>').append($('<td>', {
            colspan: 12, class: 'text-center', text: texto
        })));
    }

    function mostrar(pacientes) {
        if (!Array.isArray(pacientes)) {
            mensaje('No se pudo cargar la lista de pacientes.');
            return;
        }
        if (!pacientes.length) {
            anteriores = [];
            mensaje('No hay pacientes entre 12 y 48 horas sin nueva evaluación.');
            return;
        }
        $contador.text(pacientes.length).show();
        $boton.addClass('con-pacientes');
        $tbody.empty();
        $.each(pacientes, function (i, paciente) {
            var $fila = $('<tr>');
            $fila.append($('<td>').text(paciente.nro_emergencia || ''));
            $fila.append($('<td>').text(paciente.fecha_hora_atencion || '—'));
            $fila.append($('<td>').text(paciente.fecha_hora_ultima_evaluacion || '—'));
            $fila.append($('<td>').text(paciente.tiempo_sin_evaluacion || '—'));
            $fila.append($('<td>').text(paciente.paciente));
            $fila.append($('<td>').text(paciente.dni_beneficiario || ''));
            $fila.append($('<td>').text(paciente.sexo || ''));
            $fila.append($('<td>').text(paciente.edad == null ? '' : paciente.edad));
            $fila.append($('<td>').text(paciente.fecha_hora_bloqueo || ''));
            $fila.append($('<td>').text(paciente.tiempo_restante_bloqueo || ''));

            var nivel = Number(paciente.nivel_seguimiento);
            var desbloqueada = paciente.desbloqueada === true || paciente.desbloqueada === 't' || paciente.desbloqueada === 'true';
            var bloqueado = nivel >= 3 && !desbloqueada;
            var claseBadge = bloqueado ? 'label-danger' : (nivel === 1 ? 'label-warning' : (nivel === 2 ? 'label-danger' : 'label-success'));
            var textoSeguimiento = bloqueado ? 'BLOQUEADO' : (nivel >= 3 ? 'DESBLOQUEADO' : paciente.seguimiento);
            var $badge = $('<span>').addClass('label ' + claseBadge).text(textoSeguimiento);
            $fila.append($('<td>').append($badge));

            var $acciones = $('<td>').addClass('text-center');
            var html = '';
            var idEmergencia = Number(paciente.nro_emergencia);
            var idValido = isFinite(idEmergencia) && Math.floor(idEmergencia) === idEmergencia && idEmergencia > 0;

            if (idValido) {
                <?php if (!empty($permiso->lectura)): ?>
                    <?php if ($permiso->crear == 1): ?>
                        if (!bloqueado) {
                            html += '<a href="/formulario_evaluacion_emergencia/' + idEmergencia + '" class="btn btn-primary btn-xs" title="Registrar evaluación" aria-label="Registrar evaluación"><i class="fa fa-edit"></i></a> ';
                        }
                    <?php endif; ?>
                    if (!paciente.sin_evaluaciones) {
                        html += '<a href="/ver_atenciones_evaluacion/' + idEmergencia + '/3/2" class="btn btn-warning btn-xs" title="Ver evaluaciones" aria-label="Ver evaluaciones"><i class="fa fa-eye"></i></a> ';
                    }
                <?php endif; ?>
                <?php if ($puedeDarAlta): ?>
                    if (bloqueado) {
                        html += '<a href="/emergencia/alta_regularizacion/' + idEmergencia + '" class="btn btn-success btn-xs" title="Registrar alta de regularización" aria-label="Registrar alta de regularización"><i class="fa fa-sign-out"></i></a> ';
                    } else if (nivel >= 2) {
                        html += '<a href="/alta_medica/<?php echo (int) Auth::user()->id; ?>/' + idEmergencia + '" class="btn btn-success btn-xs" title="Registrar alta" aria-label="Registrar alta"><i class="fa fa-sign-out"></i></a> ';
                    }
                <?php endif; ?>
                if (bloqueado) {
                    html += '<button type="button" class="btn btn-warning btn-xs alerta-solicitar-desbloqueo" data-id="' + idEmergencia + '" title="Solicitar desbloqueo" aria-label="Solicitar desbloqueo"><i class="fa fa-unlock"></i></button>';
                }
            }
            $acciones.append(html);
            $fila.append($acciones);
            $tbody.append($fila);
        });

        var ids = pacientes.map(function (p) { return p.nro_emergencia; });
        var nuevos = ids.some(function (id) { return anteriores.indexOf(id) === -1; });
        if ($modal.is(':visible')) {
            anteriores = ids;
        } else if (nuevos && !$('.modal.in, .bootbox').length && !(window.Swal && Swal.isVisible())) {
            anteriores = ids;
            $modal.modal('show');
        }
    }

    function consultar() {
        if (cargando) { return; }
        cargando = true;
        $.ajax({
            url: "{{ url('/obtener_pacientes_sin_reciente_evo') }}",
            dataType: 'json',
            cache: false,
            timeout: 30000
        }).done(mostrar).fail(function () {
            mensaje('No se pudo cargar la lista de pacientes. Vuelva a abrir la alerta para reintentar.');
        }).always(function () { cargando = false; });
    }

    $tbody.on('click', '.alerta-solicitar-desbloqueo', function () {
        var idEmergencia = $(this).data('id');
        bootbox.prompt('Motivo de la solicitud de desbloqueo (obligatorio)', function (motivo) {
            if (motivo === null) { return; }
            $.ajax({
                url: "{{ url('/emergencia/desbloqueo/solicitar') }}",
                type: 'POST',
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", id_emergencia: idEmergencia, motivo: motivo }
            }).done(function (respuesta) {
                bootbox.alert(respuesta.mensaje || 'Solicitud enviada al jefe de guardia.');
            }).fail(function (xhr) {
                var respuesta = xhr.responseJSON || {};
                bootbox.alert(respuesta.mensaje || 'No se pudo solicitar el desbloqueo.');
            });
        });
    });

    $boton.on('click', function () {
        $modal.modal('show');
        consultar();
    });
    consultar();
    if (intervalo > 0) { setInterval(consultar, intervalo); }
});
</script>

