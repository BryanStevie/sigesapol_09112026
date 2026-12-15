<?php

namespace App\UseCases\ControlEmergencia;

use App\Models\EmergenciaDesbloqueo;
use Carbon\Carbon;
use DB;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Solicitud, autorización y consumo del desbloqueo (RN-07).
 * Los errores de negocio se lanzan como DomainException.
 */
class GestionarDesbloqueoUseCase
{
    private $seguimiento;

    public function __construct(ObtenerSeguimientoEmergenciaUseCase $seguimiento)
    {
        $this->seguimiento = $seguimiento;
    }

    public function solicitar($user, $idEmergencia, $motivo)
    {
        $motivo = $this->motivoObligatorio($motivo);
        $this->exigirBloqueada($user, $idEmergencia);

        if (EmergenciaDesbloqueo::where('id_emergencia', $idEmergencia)->where('estado', EmergenciaDesbloqueo::SOLICITADO)->exists()) {
            throw new \DomainException('Ya hay una solicitud pendiente para este paciente.');
        }

        $d = new EmergenciaDesbloqueo();
        $d->id_emergencia = $idEmergencia;
        $d->id_user_solicita = $user->id;
        $d->fecha_solicitud = Carbon::now();
        $d->motivo_solicitud = $motivo;
        $d->estado = EmergenciaDesbloqueo::SOLICITADO;
        $d->save();

        return $d;
    }

    public function autorizar($user, $idDesbloqueo, $motivo)
    {
        $motivo = $this->motivoObligatorio($motivo);
        $d = EmergenciaDesbloqueo::find($idDesbloqueo);
        if (!$d || (int) $d->estado !== EmergenciaDesbloqueo::SOLICITADO) {
            throw new \DomainException('La solicitud ya no está pendiente.');
        }
        $this->exigirBloqueada($user, $d->id_emergencia);

        $d->id_user_autoriza = $user->id;
        $d->fecha_autoriza = Carbon::now();
        $d->motivo_autoriza = $motivo;
        // La vigencia usa el reloj de la BD, igual que la consulta que la verifica.
        $d->vigente_hasta = DB::raw("localtimestamp + " . (int) config('control_emergencia.vigencia_desbloqueo_horas') . " * interval '1 hour'");
        $d->estado = EmergenciaDesbloqueo::AUTORIZADO;
        $d->save();
    }

    /**
     * Al guardarse una evaluación, el desbloqueo vigente queda consumido.
     */
    public function consumir($idEmergencia, $idEvaluacion)
    {
        try {
            EmergenciaDesbloqueo::where('id_emergencia', $idEmergencia)
                ->where('estado', EmergenciaDesbloqueo::AUTORIZADO)
                ->update(array('estado' => EmergenciaDesbloqueo::CONSUMIDO, 'id_evaluacion_consumo' => $idEvaluacion));
            // Una solicitud que quedó sin atender ya no tiene sentido.
            EmergenciaDesbloqueo::where('id_emergencia', $idEmergencia)
                ->where('estado', EmergenciaDesbloqueo::SOLICITADO)
                ->update(array('estado' => EmergenciaDesbloqueo::RECHAZADO));
        } catch (Exception $ex) {
            Log::error('ControlEmergencia: no se pudo consumir el desbloqueo de ' . (int) $idEmergencia . ': ' . $ex->getMessage());
        }
    }

    private function motivoObligatorio($motivo)
    {
        $motivo = trim((string) $motivo);
        if ($motivo === '') {
            throw new \DomainException('El motivo es obligatorio.');
        }
        return mb_substr($motivo, 0, 500, 'UTF-8');
    }

    private function exigirBloqueada($user, $idEmergencia)
    {
        $items = $this->seguimiento->porIds($user->id_establecimiento, array((int) $idEmergencia));
        if (!count($items) || !$items[0]['bloqueado']) {
            throw new \DomainException('El paciente no tiene el registro bloqueado.');
        }
        if ($items[0]['tope']) {
            throw new \DomainException('Se superó el tope de antigüedad: no admite desbloqueo.');
        }
    }
}
