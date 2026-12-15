{{--
    Alerta global de atenciones pendientes.
    Incluir al FINAL de frontend/includes/nav.blade.php:
        @if(!Auth::guest() && !$bloquear_nav)
            @include('frontend.includes_auditoria.alerta_atenciones_pendientes')
        @endif
    Usa SweetAlert2 v10 (Swal.fire) con diseño propio (no depende del CSS 6.6.9 del master).
    OJO: no usar swal(...) -> ese nombre lo pisa public/sweetalert/sweetalert.min.js.
--}}
<style>
    /* ---- contenedor ---- */
    .ap-popup { padding: 0 !important; border-radius: 10px !important; overflow: hidden; width: 460px !important; max-width: 95vw; font-family: inherit; }
    .ap-popup .swal2-header { display: none !important; }
    .ap-content { padding: 0 !important; margin: 0 !important; text-align: left !important; font-size: 14px !important; color: #333; }

    /* ---- cabecera ---- */
    .ap-head { display: flex; align-items: center; gap: 14px; padding: 18px 20px; background: linear-gradient(135deg, #f59f00 0%, #e8590c 100%); color: #fff; }
    .ap-head-icon { width: 46px; height: 46px; border-radius: 50%; background: rgba(255,255,255,.22); display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0; animation: ap-ring 2.4s ease-in-out infinite; }
    .ap-head-text { flex: 1; min-width: 0; }
    .ap-head-title { font-size: 17px; font-weight: 600; line-height: 1.2; }
    .ap-head-sub { font-size: 13px; opacity: .92; margin-top: 3px; }
    .ap-total { font-size: 26px; font-weight: 700; line-height: 1; background: #fff; color: #e8590c; border-radius: 8px; padding: 6px 12px; min-width: 52px; text-align: center; }

    /* ---- lista de módulos ---- */
    .ap-list { list-style: none; margin: 0; padding: 8px 0; max-height: 260px; overflow-y: auto; }
    .ap-item { display: flex; align-items: center; gap: 12px; padding: 10px 20px; border-bottom: 1px solid #f1f1f1; }
    .ap-item:last-child { border-bottom: 0; }
    .ap-item:hover { background: #fafafa; }
    .ap-item-icon { width: 34px; height: 34px; border-radius: 8px; background: #fff4e6; color: #e8590c; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
    .ap-item-name { flex: 1; font-weight: 500; }
    .ap-item-count { background: #e03131; color: #fff; font-size: 12px; font-weight: 700; border-radius: 12px; padding: 3px 9px; min-width: 28px; text-align: center; }
    .ap-item-link { font-size: 13px; color: #1c7ed6 !important; text-decoration: none !important; white-space: nowrap; }
    .ap-item-link:hover { text-decoration: underline !important; }

    /* varios tipos: cada fila es un botón */
    .ap-multi .ap-item { cursor: pointer; transition: background .15s; }
    .ap-multi .ap-item:hover { background: #fff4e6; }
    .ap-item-go { font-size: 12px; font-weight: 600; color: #e8590c; border: 1px solid #ffc078; border-radius: 6px; padding: 4px 10px; white-space: nowrap; background: #fff; }
    .ap-multi .ap-item:hover .ap-item-go { background: #e8590c; color: #fff; border-color: #e8590c; }

    /* ---- pie ---- */
    .ap-foot { padding: 8px 20px; font-size: 11px; color: #999; background: #fafafa; border-top: 1px solid #eee; }
    .ap-actions { margin: 0 !important; padding: 14px 20px !important; width: 100% !important; box-sizing: border-box; justify-content: flex-end !important; border-top: 1px solid #eee; background: #fff; }
    .ap-btn { font-size: 14px !important; padding: 7px 16px !important; margin: 0 0 0 8px !important; border-radius: 6px !important; box-shadow: none !important; }
    .ap-btn-primary { background: #e8590c !important; border-color: #d9480f !important; color: #fff !important; }
    .ap-btn-primary:hover { background: #d9480f !important; }
    .ap-btn:focus, .ap-btn:active:focus { outline: none !important; box-shadow: 0 0 0 3px rgba(232, 89, 12, .25) !important; }

    @keyframes ap-ring {
        0%, 70%, 100% { transform: rotate(0); }
        75% { transform: rotate(14deg); } 80% { transform: rotate(-12deg); }
        85% { transform: rotate(8deg); }  90% { transform: rotate(-6deg); }
    }
</style>
<script>
(function () {
    'use strict';

    var CFG = {
        url:        '{{ url("/alertas/atenciones_pendientes") }}',
        cadaMs:     60 * 1000,         // consulta al servidor cada 60 s
        posponerMs: 3 * 60 * 1000,     // "Recordar luego" = 3 min
        storageKey: 'alerta_pend_{{ Auth::user()->id }}'
    };

    // Ícono Font Awesome 4 por módulo (el servidor puede mandar d.icono para sobreescribir)
    var ICONOS = {
        'emergencia':       'fa-ambulance',
        'hospitalización':  'fa-bed',
        'hospitalizacion':  'fa-bed',
        'consulta externa': 'fa-stethoscope',
        'interconsulta':    'fa-exchange',
        'laboratorio':      'fa-flask',
        'radiología':       'fa-film',
        'farmacia':         'fa-medkit'
    };

    // ---- estado compartido entre pestañas (localStorage) -----------------
    function leer() {
        try { return JSON.parse(localStorage.getItem(CFG.storageKey)) || {}; }
        catch (e) { return {}; }
    }
    function guardar(obj) {
        try { localStorage.setItem(CFG.storageKey, JSON.stringify(obj)); } catch (e) {}
    }
    function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
    function icono(d) {
        if (d.icono) return d.icono;
        return ICONOS[String(d.modulo).toLowerCase()] || 'fa-file-text-o';
    }
    function hora() {
        var f = new Date(), h = f.getHours(), m = f.getMinutes();
        return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
    }

    // ---- lógica principal -------------------------------------------------
    function revisar() {
        if (document.hidden) return;
        if (window.Swal && Swal.isVisible()) return;

        var st = leer();
        var ahora = Date.now();

        if (st.ultimaConsulta && ahora - st.ultimaConsulta < CFG.cadaMs - 2000) return;
        st.ultimaConsulta = ahora;
        guardar(st);

        $.ajax({ url: CFG.url, dataType: 'json', cache: false })
            .done(function (r) {
                if (!r || !r.total) { st.ultimoTotal = 0; guardar(st); return; }

                var pospuesto = st.posponerHasta && ahora < st.posponerHasta;
                var aumento   = r.total > (st.ultimoTotal || 0);

                st.ultimoTotal = r.total;
                guardar(st);

                if (!pospuesto || aumento) mostrar(r);
            });
    }

    function posponer() {
        var st = leer();
        st.posponerHasta = Date.now() + CFG.posponerMs;
        guardar(st);
    }

    function mostrar(r) {
        var detalle = r.detalle || [];
        if (!detalle.length) return;

        var total  = parseInt(r.total, 10) || 0;
        var unico  = detalle.length === 1;      // un solo tipo de atención
        var plural = total === 1 ? 'atención' : 'atenciones';
        var sub    = unico
            ? total + ' ' + plural + ' en ' + esc(detalle[0].modulo)
            : total + ' ' + plural + ' en ' + detalle.length + ' módulos';

        var html =
            '<div class="ap-head">' +
                '<div class="ap-head-icon"><i class="fa fa-bell"></i></div>' +
                '<div class="ap-head-text">' +
                    '<div class="ap-head-title">Pendientes por atender</div>' +
                    '<div class="ap-head-sub">' + sub + '</div>' +
                '</div>' +
                '<div class="ap-total">' + total + '</div>' +
            '</div>' +
            '<ul class="ap-list' + (unico ? '' : ' ap-multi') + '">';

        $.each(detalle, function (i, d) {
            html +=
                '<li class="ap-item" data-url="' + esc(d.url) + '">' +
                    '<span class="ap-item-icon"><i class="fa ' + esc(icono(d)) + '"></i></span>' +
                    '<span class="ap-item-name">' + esc(d.modulo) + '</span>' +
                    '<span class="ap-item-count">' + (parseInt(d.cantidad, 10) || 0) + '</span>' +
                    (unico
                        ? '<a class="ap-item-link" href="' + esc(d.url) + '">Ver <i class="fa fa-angle-right"></i></a>'
                        : '<span class="ap-item-go">Ir <i class="fa fa-arrow-right"></i></span>') +
                '</li>';
        });

        html += '</ul><div class="ap-foot"><i class="fa fa-clock-o"></i> Actualizado a las ' + hora() + '</div>';

        Swal.fire({
            html: html,
            width: 460,
            padding: 0,
            // 1 tipo  -> botón "Ir a X" + "Recordar"
            // varios  -> solo "Recordar"; cada fila es su propio botón
            showConfirmButton: unico,
            showCancelButton: true,
            reverseButtons: true,
            focusConfirm: unico,
            buttonsStyling: false,
            allowOutsideClick: false,
            confirmButtonText: 'Ir a ' + esc(detalle[0].modulo) + ' <i class="fa fa-arrow-right"></i>',
            cancelButtonText: '<i class="fa fa-clock-o"></i> Recordar en 3 min',
            customClass: {
                popup:         'ap-popup',
                content:       'ap-content',   // en v10 el contenedor del html se llama "content"
                actions:       'ap-actions',
                confirmButton: 'btn ap-btn ap-btn-primary',
                cancelButton:  'btn btn-default ap-btn'
            },
            didOpen: function (popup) {
                // Clic en cualquier fila (o en "Ver"): pospone y navega a ese módulo
                $(popup).on('click', '.ap-item', function (e) {
                    e.preventDefault();
                    posponer();
                    window.location = $(this).data('url');
                });
            }
        }).then(function (res) {
            posponer();   // cualquier cierre pospone
            if (res.isConfirmed) window.location = detalle[0].url;
        });
    }

    // ---- arranque ---------------------------------------------------------
    $(function () {
        setTimeout(revisar, 3000);
        setInterval(revisar, CFG.cadaMs);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) revisar();
        });
    });
})();
</script>
