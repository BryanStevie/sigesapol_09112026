{{--
    RF-AUD-01: resumen, columna "Seguimiento" y cuadro agrupado de la Lista de Evaluaciones - Emergencia.
    Incluir dentro de @section('renderjs'). La tabla llama a window.segEmergenciaPintar() al dibujarse.
--}}
<style>
    .seg-badge { display: inline-block; padding: 3px 7px; border-radius: 4px; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .seg-1 { background: #ffe066; color: #333; }
    .seg-2 { background: #f76707; color: #fff; }
    .seg-3 { background: #c92a2a; color: #fff; }
    #seg-resumen { display: none; margin: 10px 15px; }
    .seg-bloque { text-align: left; font-size: 14px; border-bottom: 1px solid #eee; padding: 10px 0; }
    .seg-lista { max-height: 340px; overflow-y: auto; }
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
        reaparece: {{ (int) config('control_emergencia.reaparicion_cuadro_minutos') }} * 60000,
        bloqueoActivo: {{ config('control_emergencia.bloqueo_activo') ? 'true' : 'false' }},
        h1: {{ (int) config('control_emergencia.umbral_recordatorio_horas') }},
        h2: {{ (int) config('control_emergencia.umbral_alerta_horas') }},
        h3: {{ (int) config('control_emergencia.umbral_bloqueo_horas') }},
        clave: 'seg_emergencia_{{ Auth::user()->id }}'
    };
    var ultimo = null;   // última respuesta del servidor

    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }

    function etiqueta(i) {
        if (i.bloqueado) { return '<span class="seg-badge seg-3">BLOQUEADO ' + i.horas + ' h</span>'; }
        if (i.nivel === 3) { return '<span class="seg-badge seg-3">PENDIENTE ' + i.horas + ' h</span>'; }
        if (i.nivel === 2) { return '<span class="seg-badge seg-2">PENDIENTE ' + i.horas + ' h</span>'; }
        if (i.nivel === 1) { return '<span class="seg-badge seg-1">RECORDATORIO ' + i.horas + ' h</span>'; }
        return '';
    }

    function mensaje(i) {
        var p = '<b>' + esc(i.paciente) + '</b>';
        if (i.tope) {
            return 'Esta emergencia de ' + p + ' (inicio: ' + i.fecha_atencion + ') no admite nuevas evaluaciones. Si el paciente volvió a ser atendido, registre un nuevo ingreso por Triaje / Admisión. Para cerrar esta emergencia use el alta de regularización.';
        }
        if (i.bloqueado) {
            return 'No se puede registrar una nueva evaluación: el paciente ' + p + ' lleva más de ' + CFG.h3 + ' horas sin registro de atención. Registre el alta o solicite el desbloqueo al jefe de guardia.';
        }
        if (i.nivel === 1) {
            return 'El paciente ' + p + ' tiene más de ' + CFG.h1 + ' horas sin registro de atención, favor verifique.';
        }
        var t = 'El paciente ' + p + ' tiene más de ' + (i.nivel === 3 ? CFG.h3 : CFG.h2) + ' horas sin registro de atención y está pendiente de alta.';
        if (i.nivel === 2 && CFG.bloqueoActivo) {
            t += ' Registre una evaluación o el alta antes de las ' + CFG.h3 + ' horas; pasado ese plazo se bloqueará el registro de evaluaciones. Se bloqueará el: ' + i.hora_bloqueo + '.';
        }
        return t;
    }

    function detalle(i) {
        return i.sin_evaluaciones
            ? 'Sin evaluaciones registradas (atendido ' + i.fecha_atencion + ')'
            : 'Último registro: ' + i.ultimo_registro + ' (hace ' + i.horas + ' h)';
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

    function mostrarCuadro() {
        var html = '<div class="seg-lista">';
        $.each(ultimo.items, function (k, i) {
            html += '<div class="seg-bloque">' + etiqueta(i) + '<div>' + mensaje(i) + '</div><small>' + detalle(i) + '</small><div>' + botones(i) + '</div></div>';
        });
        html += '</div>';
        Swal.fire({ title: 'Pacientes sin registro de atención', html: html, width: 640, confirmButtonText: 'Entendido', allowOutsideClick: false });
    }

    // RN-11: reaparece cada 30 min, o antes si entra un paciente nuevo.
    function decidirCuadro() {
        if (!ultimo.items.length || (window.Swal && Swal.isVisible())) { return; }
        var st = {};
        try { st = JSON.parse(sessionStorage.getItem(CFG.clave)) || {}; } catch (e) {}
        var ids = $.map(ultimo.items, function (i) { return i.id; });
        var hayNuevo = $.grep(ids, function (id) { return $.inArray(id, st.ids || []) === -1; }).length > 0;
        if (!hayNuevo && Date.now() - (st.vez || 0) < CFG.reaparece) { return; }
        try { sessionStorage.setItem(CFG.clave, JSON.stringify({ vez: Date.now(), ids: ids })); } catch (e) {}
        mostrarCuadro();
    }

    function pintarResumen() {
        var r = ultimo.resumen;
        if (!$('#seg-resumen').length) {
            $('#tblEmergenciaTriaje').closest('.panel').before('<div id="seg-resumen" class="alert"></div>');
        }
        if (!r.n) { $('#seg-resumen').hide(); return; }
        var clase = (r.bloqueados || r.pendientes) ? 'alert-danger' : 'alert-warning';
        $('#seg-resumen').removeClass('alert-danger alert-warning').addClass(clase).html(
            '<button type="button" class="close">&times;</button>' +
            r.n + ' paciente(s) sin registro de atención: ' + r.bloqueados + ' bloqueado(s), ' + r.pendientes +
            ' pendiente(s) de alta y ' + r.recordatorios + ' con recordatorio. ' +
            '<button type="button" class="btn btn-default btn-xs seg-ver">Ver detalle</button>'
        ).show();
    }

    function pintarFilas() {
        $.each(ultimo.filas, function (k, i) {
            var celda = $('.seg-cell[data-id="' + i.id + '"]').html(etiqueta(i));
            if (!i.bloqueado) { return; }
            celda.closest('tr').find('a[href="/formulario_evaluacion_emergencia/' + i.id + '"]')
                .removeAttr('href').attr('disabled', 'disabled');
            celda.append('<div style="margin-top:4px">' + botones(i) + '</div>');
        });
    }

    function consultar(conCuadro) {
        var ids = $('.seg-cell').map(function () { return $(this).data('id'); }).get().join(',');
        // Si falla no se muestra nada: la lista sigue funcionando (CA-18).
        $.ajax({ url: CFG.url, data: { ids: ids }, dataType: 'json', cache: false }).done(function (r) {
            ultimo = r;
            pintarResumen();
            pintarFilas();
            if (conCuadro) { decidirCuadro(); }
        });
    }

    window.segEmergenciaPintar = function () { consultar(true); };

    $(document)
        .on('click', '#seg-resumen .close', function () { $('#seg-resumen').hide(); })
        .on('click', '.seg-ver', function () { mostrarCuadro(); })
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

    setInterval(function () { consultar(true); }, CFG.cada);
})();
</script>
