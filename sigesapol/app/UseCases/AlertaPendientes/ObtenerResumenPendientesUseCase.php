<?php

namespace App\UseCases\AlertaPendientes;

use App\Models\Cita;
use App\Models\Hospitalizacione;
use App\Models\Menu;
use App\UseCases\ControlEmergencia\ObtenerSeguimientoEmergenciaUseCase;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Notificador global de pendientes (Emergencia, Hospitalización, Consulta Externa, ...).
 * Compatible con PHP 5.6 / Laravel 5.1.
 *
 * PARA AGREGAR UN TIPO NUEVO:
 *   1. Agrega una entrada en modulos().
 *   2. Crea su método contarXxx($user) que devuelva un entero y que solo
 *      delegue en un método estático del modelo (las consultas viven en app/Models).
 *   Nada más: el JS lo pinta solo.
 */
class ObtenerResumenPendientesUseCase
{
    private $seguimiento;

    public function __construct(ObtenerSeguimientoEmergenciaUseCase $seguimiento)
    {
        $this->seguimiento = $seguimiento;
    }

    /**
     * Calcula el resumen de pendientes de un usuario.
     *
     * @param  object $user  Usuario autenticado
     * @return array         array('total' => int, 'detalle' => array[, 'errores' => array])
     */
    public function execute($user)
    {
        $detalle = array();
        $errores = array();

        foreach ($this->modulos() as $m) {
            if (empty($m['activo'])) {
                continue;   // módulo deshabilitado
            }
            // Cada módulo con su propio try: si uno falla, los demás siguen.
            try {
                if (!$this->tieneAcceso($user, $m['menu'])) {
                    continue;
                }
                $cantidad = (int) call_user_func(array($this, $m['metodo']), $user);
            } catch (Exception $e) {
                Log::error('AlertaPendientes [' . $m['clave'] . ']: ' . $e->getMessage());
                $errores[$m['clave']] = $e->getMessage();
                continue;
            }

            if ($cantidad > 0) {
                $detalle[] = array(
                    'clave'     => $m['clave'],
                    'modulo'    => $m['modulo'],
                    'icono'     => $m['icono'],
                    'url'       => $m['url'],
                    'cantidad'  => $cantidad,
                    'prioridad' => $m['prioridad'],
                );
            }
        }

        usort($detalle, function ($a, $b) {
            return $a['prioridad'] - $b['prioridad'];
        });

        $total = 0;
        foreach ($detalle as $d) {
            $total += $d['cantidad'];
        }

        $out = array('total' => $total, 'detalle' => $detalle);
        if (config('app.debug') && count($errores) > 0) {
            $out['errores'] = $errores;   // visible solo con APP_DEBUG=true
        }
        return $out;
    }

    /**
     * Registro de módulos. El orden de 'prioridad' define el orden en la alerta.
     *  - menu   : prefijo de URL del menú que el usuario debe tener con lectura=1
     *             para ver ese módulo (null = lo ven todos).
     *  - activo : false = el módulo no se evalúa ni se muestra (sin borrarlo).
     *  - metodo : método de esta clase que devuelve la cantidad.
     */
    private function modulos()
    {
        return array(
            array(
                'clave'     => 'emergencia',
                'activo'    => true,
                'modulo'    => 'Emergencia',
                'icono'     => 'fa-ambulance',
                'url'       => url('/all_pacientes_evaluaciones_by_emergencia'),
                'menu'      => '/all_pacientes_evaluaciones_by_emergencia',
                'prioridad' => 1,
                'metodo'    => 'contarEmergenciaSinSeguimiento',
            ),
            array(
                'clave'     => 'hospitalizacion',
                'activo'    => false,   // deshabilitado por ahora
                'modulo'    => 'Hospitalización',
                'icono'     => 'fa-bed',
                'url'       => url('/all_hospitalizacion_by_farmacia'),  // TODO: confirmar
                'menu'      => null,                                   // TODO
                'prioridad' => 2,
                'metodo'    => 'contarHospitalizacion',
            ),
            array(
                'clave'     => 'consulta_externa',
                'activo'    => false,   // deshabilitado por ahora
                'modulo'    => 'Consulta Externa',
                'icono'     => 'fa-stethoscope',
                'url'       => url('/all_citas_medico_atenciones'),     // TODO: confirmar
                'menu'      => null,                                   // TODO
                'prioridad' => 3,
                'metodo'    => 'contarConsultaExterna',
            ),
        );
    }

    // =====================================================================
    // Conteos: solo extraen datos del usuario y delegan en el modelo.
    // =====================================================================

    // Niveles de alerta y bloqueo de los pacientes propios (primera atención).
    private function contarEmergenciaSinSeguimiento($user)
    {
        $datos = $this->seguimiento->listar($user);

        return $datos['resumen']['bloqueados'] + $datos['resumen']['pendientes'];
    }

    private function contarHospitalizacion($user)
    {
        return;
        //return Hospitalizacione::contarActivasPorFarmacia((int) $user->id_farmacia);
        //====================== CODIGO PARA IMPLEMENTARLO EN EL MODELO ↓
        /**
         * Cantidad de hospitalizaciones activas de una farmacia.
         * TODO: reemplazar por el WHERE de sp_hospitalizacion_atencion_pendiente
         */
        /*
        public static function contarActivasPorFarmacia($idFarmacia)
        {
            $r = DB::selectOne("
                SELECT COUNT(*) AS cantidad
                FROM hospitalizaciones h
                WHERE h.id_farmacia = ?
                AND h.estado = 1
                AND h.fecha_salida IS NULL
            ", array((int) $idFarmacia));
            return $r ? (int) $r->cantidad : 0;
        }*/
    }

    private function contarConsultaExterna($user)
    {
        return;
        //return Cita::contarPendientesDelDia();
        //====================== CODIGO PARA IMPLEMENTARLO EN EL MODELO ↓
        /**
         * Cantidad de citas registradas para hoy.
         * TODO: regla real de cita pendiente de atencion
         */
        /*
        public static function contarPendientesDelDia()
        {
            $r = DB::selectOne("
                SELECT COUNT(*) AS cantidad
                FROM citas c
                WHERE c.fecha_hora::date = CURRENT_DATE
                AND c.id_estado_reg = 1
            ", array());
            return $r ? (int) $r->cantidad : 0;
        }*/
    }

    /**
     * ¿El usuario tiene permiso de lectura sobre el menú indicado?
     * menu null o vacío = sin restricción.
     */
    private function tieneAcceso($user, $menuUrl)
    {
        if ($menuUrl === null || $menuUrl === '') {
            return true;
        }
        return Menu::tieneLecturaPorPrefijo((int) $user->id, $menuUrl);
    }
}
