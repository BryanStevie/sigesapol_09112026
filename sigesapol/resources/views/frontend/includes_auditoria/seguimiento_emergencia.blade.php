{{-- Seguimiento por fila y solicitudes de desbloqueo en Evaluaciones. --}}
<style>
    .seg-badge { display: inline-block; padding: 3px 7px; border-radius: 4px; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .seg-1 { background: #ffe066; color: #333; }
    .seg-2 { background: #f76707; color: #fff; }
    .seg-3 { background: #c92a2a; color: #fff; }
</style>
<script>
(function () {
    'use strict';

    var CFG = {
        url: '{{ url("/emergencia/seguimiento") }}',
        urlSolicitar: '{{ url("/emergencia/desbloqueo/solicitar") }}',
        token: '{{ csrf_token() }}',
        puedeRegistrar: {{ (Auth::user()->tipo_registro == 1 && $permiso->crear == 1) ? 'true' : 'false' }},
        cada: {{ (int) config('control_emergencia.consulta_minutos') }} * 60000,
        bloqueoActivo: {{ config('control_emergencia.bloqueo_activo') ? 'true' : 'false' }}
    };

    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }

    function etiqueta(i) {
        if (i.bloqueado) { return '<span class="seg-badge seg-3">BLOQUEADO ' + i.horas + ' h</span>'; }
        if (i.nivel === 3) { return '<span class="seg-badge seg-3">PENDIENTE ' + i.horas + ' h</span>'; }
        if (i.nivel === 2) { return '<span class="seg-badge seg-2">PENDIENTE ' + i.horas + ' h</span>'; }
        if (i.nivel === 1) { return '<span class="seg-badge seg-1">RECORDATORIO ' + i.horas + ' h</span>'; }
        return '';
    }

    function botones(i) {
        if (!CFG.puedeRegistrar) { return ''; }
        var requiereRegularizar = CFG.bloqueoActivo && (i.tope || i.nivel === 3);
        var h = '';
        if (!i.bloqueado) {
            h += '<a class="btn btn-primary btn-xs" target="_blank" href="/formulario_evaluacion_emergencia/' + i.id + '">Registrar evaluación</a> ';
        }
        if (requiereRegularizar) {
            h += '<a class="btn btn-default btn-xs" target="_blank" href="/emergencia/alta_regularizacion/' + i.id + '">Registrar alta</a> ';
        } else if (i.nivel >= 2) {
            // El alta normal se registra desde el formulario de evaluación.
            h += '<a class="btn btn-default btn-xs" target="_blank" href="/formulario_evaluacion_emergencia/' + i.id + '">Registrar alta</a> ';
        }
        if (i.bloqueado && !i.tope) {
            h += '<button type="button" class="btn btn-warning btn-xs seg-desbloquear" data-id="' + i.id + '">Solicitar desbloqueo</button>';
        }
        return h;
    }

    function consultar() {
        var ids = $('.seg-cell').map(function () { return $(this).data('id'); }).get().join(',');
        if (!ids) { return; }
        $.ajax({ url: CFG.url, data: { ids: ids, solo_filas: 1 }, dataType: 'json', cache: false }).done(function (r) {
            $.each(r.filas, function (k, i) {
                var celda = $('.seg-cell[data-id="' + i.id + '"]').html(etiqueta(i));
                var url = '/formulario_evaluacion_emergencia/' + i.id;
                var fila = celda.closest('tr');
                if (!i.bloqueado) {
                    fila.find('a[data-seg-href="' + url + '"]').attr('href', url).removeAttr('disabled data-seg-href');
                    return;
                }
                fila.find('a[href="' + url + '"]').attr('data-seg-href', url).removeAttr('href').attr('disabled', 'disabled');
                celda.append('<div style="margin-top:4px">' + botones(i) + '</div>');
            });
        });
    }

    window.segEmergenciaPintar = consultar;
    $(document)
        .on('click', '.seg-desbloquear', function () {
            var id = $(this).data('id');
            if (window.Swal) { Swal.close(); }
            bootbox.prompt('Motivo de la solicitud de desbloqueo (obligatorio)', function (motivo) {
                if (motivo === null) { return; }
                $.ajax({ url: CFG.urlSolicitar, type: 'POST', dataType: 'json', data: { _token: CFG.token, id_emergencia: id, motivo: motivo } })
                    .done(function (r) { bootbox.alert(esc(r.mensaje)); })
                    .fail(function (x) { bootbox.alert(esc((x.responseJSON && x.responseJSON.mensaje) || 'No se pudo enviar la solicitud.')); });
            });
        });

    setInterval(consultar, CFG.cada);
})();
</script>
@include('frontend.includes_auditoria.alerta_sin_evolucion')
