<?php

namespace App\UseCases\ControlEmergencia;

use App\Models\Emergencia;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Validación en servidor del bloqueo (RN-05, RN-09, RN-12).
 */
class ValidarRegistroEvaluacionUseCase
{
    private $seguimiento;

    public function __construct(ObtenerSeguimientoEmergenciaUseCase $seguimiento)
    {
        $this->seguimiento = $seguimiento;
    }

    /**
     * Nueva evaluación. Devuelve el mensaje de rechazo o null si se permite.
     */
    public function mensajeBloqueo($idEmergencia)
    {
        $cfg = config('control_emergencia');
        if (!$cfg['bloqueo_activo']) {
            return null;
        }
        try {
            $item = $this->seguimiento->evaluarEmergencia($idEmergencia);
            if ($item === null || !$item['bloqueado']) {
                return null;
            }
            if ($item['tope']) {
                return $this->mensajeTope($item['fecha_atencion']);
            }
            return 'No se puede registrar una nueva evaluación: el paciente ' . e($item['paciente'])
                . ' lleva más de ' . $cfg['umbral_bloqueo_horas'] . ' horas sin registro de atención.'
                . ' Registre el alta o solicite el desbloqueo al jefe de guardia.';
        } catch (Exception $ex) {
            // Falla abierta: no se detiene la atención de una emergencia.
            Log::error('ControlEmergencia: no se pudo validar la emergencia ' . (int) $idEmergencia . ': ' . $ex->getMessage());
            return null;
        }
    }

    /**
     * Edición de una evaluación ya registrada: solo aplica el tope (P-06).
     */
    public function mensajeTopeEdicion($idEvaluacion)
    {
        $cfg = config('control_emergencia');
        if (!$cfg['bloqueo_activo']) {
            return null;
        }
        try {
            $inicio = Emergencia::inicioAtencionDeEvaluacionAbierta($idEvaluacion, $cfg['tope_antiguedad_dias']);

            return $inicio === null ? null : $this->mensajeTope(Carbon::parse($inicio)->format('d/m/Y H:i'));
        } catch (Exception $ex) {
            Log::error('ControlEmergencia: no se pudo validar la evaluación ' . (int) $idEvaluacion . ': ' . $ex->getMessage());
            return null;
        }
    }

    private function mensajeTope($inicio)
    {
        return 'Esta emergencia (inicio: ' . $inicio . ') no admite nuevas evaluaciones.'
            . ' Si el paciente volvió a ser atendido, registre un nuevo ingreso por Triaje / Admisión.'
            . ' Para cerrar esta emergencia use el alta de regularización.';
    }
}
