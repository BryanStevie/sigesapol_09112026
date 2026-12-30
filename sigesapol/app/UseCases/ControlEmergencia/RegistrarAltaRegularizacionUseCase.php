<?php

namespace App\UseCases\ControlEmergencia;

use App\Models\Cama;
use App\Models\Emergencia;
use Carbon\Carbon;
use DB;

/**
 * Alta de regularización (RN-08, CU-05): fecha y hora reales más motivo.
 */
class RegistrarAltaRegularizacionUseCase
{
    private $seguimiento;

    public function __construct(ObtenerSeguimientoEmergenciaUseCase $seguimiento)
    {
        $this->seguimiento = $seguimiento;
    }

    /**
     * La emergencia si admite alta de regularización; si no, DomainException.
     */
    public function datos($user, $idEmergencia)
    {
        $emergencia = Emergencia::where('id', $idEmergencia)->lockForUpdate()->first();
        $prestacion = $emergencia->getIdPrestacionid_Ext($idEmergencia);
        if (!$prestacion) {
            throw new \DomainException('La emergencia no tiene una prestación registrada.');
        }

        $items = config('control_emergencia.bloqueo_activo')
            ? $this->seguimiento->porIds($user->id_establecimiento, array((int) $idEmergencia))
            : array();

        if (!count($items) || ($items[0]['nivel'] < NivelSeguimiento::CRITICO && !$items[0]['tope'])) {
            throw new \DomainException('Esta emergencia no requiere alta de regularización.');
        }
        return $items[0];
    }

    public function execute($user, $idEmergencia, $fecha, $hora, $motivo)
    {
        $item = $this->datos($user, $idEmergencia);

        $motivo = trim((string) $motivo);
        if ($motivo === '') {
            throw new \DomainException('El motivo es obligatorio.');
        }
        $texto = trim($fecha) . ' ' . trim($hora);
        $real = \DateTime::createFromFormat('d-m-Y H:i', $texto);
        if (!$real || $real->format('d-m-Y H:i') !== $texto) {
            throw new \DomainException('Indique la fecha (DD-MM-AAAA) y la hora (HH:MM) reales del alta.');
        }
        $real = Carbon::instance($real)->second(0);
        $referencia = Carbon::createFromFormat('d/m/Y H:i', $item['ultimo_registro'])->second(0);
        if ($real->lt($referencia) || $real->gt(Carbon::now())) {
            throw new \DomainException('La fecha del alta debe estar entre el último registro (' . $item['ultimo_registro'] . ') y ahora.');
        }

        DB::transaction(function () use ($user, $idEmergencia, $real, $motivo) {
            $emergencia = Emergencia::where('id', $idEmergencia)->lockForUpdate()->first();
            if ((int) $emergencia->estado !== 3) {
                throw new \DomainException('La emergencia ya no está en atención.');
            }

            $cpms = array(1 => '99285', 2 => '99284', 3 => '99282');
            $cpm = isset($cpms[(int) $emergencia->id_prioridad]) ? $cpms[(int) $emergencia->id_prioridad] : '99281';
            $inicio = Carbon::parse($emergencia->fecha_atencion);
            $dias = max(1, (int) round(($real->timestamp - $inicio->timestamp) / 86400));

            // La estancia se asocia a la prestación activa de Emergencia (devuelve null si no hay).
            $prestacion = $emergencia->getIdPrestacionid_Ext($idEmergencia);
            if (!$prestacion) {
                throw new \DomainException('La emergencia no tiene una prestación registrada.');
            }
            $emergencia->InsertaEstancia($idEmergencia, $prestacion->id, 0, 2, $cpm, $emergencia->fecha_atencion, $user->id, $dias);

            $emergencia->origen_alta = 3;
            $emergencia->cpms_alta = $cpm;
            $emergencia->fecha_alta_medica = $real->toDateTimeString();
            $emergencia->hora_alta_medica = $real->format('H:i:s');
            $emergencia->id_tipo_egres_med = 1; // por confirmar con Auditoría: la maqueta E no lo pide
            $emergencia->id_medico_egreso = $user->id;
            $emergencia->flag_egreso = '1';
            $emergencia->estado = '5';
            $emergencia->flag_alta_regularizacion = '1';
            $emergencia->fecha_hora_alta_real = $real->toDateTimeString();
            $emergencia->motivo_regularizacion = mb_substr($motivo, 0, 500, 'UTF-8');
            $emergencia->id_user_regulariza = $user->id;

            if (!empty($emergencia->cama_estado)) {
                $cama = Cama::where('id', $emergencia->cama_estado)->first();
                // Solo si la cama no la ocupa ya otra emergencia abierta.
                $ocupada = Emergencia::where('cama_estado', $emergencia->cama_estado)
                    ->where('estado', 3)->where('id', '!=', $idEmergencia)->exists();
                if ($cama && !$ocupada) {
                    $cama->estado = 0;
                    $cama->situacion = '1';
                    $cama->save();
                }
            }

            if (!$emergencia->save()) {
                throw new \DomainException('No se pudo guardar el alta.');
            }
        });
    }
}
