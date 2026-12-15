<?php

namespace App\UseCases\ControlEmergencia;

use App\Models\Emergencia;
use App\Models\EmergenciaDesbloqueo;
use Carbon\Carbon;

/**
 * Nivel de seguimiento de las emergencias abiertas. Lo usan la lista,
 * el aviso global y la validación al registrar, para que no discrepen.
 */
class ObtenerSeguimientoEmergenciaUseCase
{
    /**
     * Pacientes en alerta, del que lleva más tiempo al que menos.
     * Cada usuario ve solo los pacientes cuya primera atención registró (emergencias.id_user_atencion;
     * las evaluaciones posteriores no lo cambian). Autorizar desbloqueos no agrega alertas ajenas.
     * (Decisión del 14/12/2026; RN-04 pide todo el establecimiento: validar con Auditoría.)
     */
    public function listar($user)
    {
        $idEstablecimiento = $user->id_establecimiento;
        // Sin establecimiento no se lista nada (0 significaría "cualquiera").
        if ((int) $idEstablecimiento <= 0) {
            return array('items' => array(), 'resumen' => $this->resumen(array()));
        }
        $items = $this->calcular((int) $idEstablecimiento, null, (int) $user->id);

        return array('items' => $items, 'resumen' => $this->resumen($items));
    }

    /**
     * Las emergencias indicadas (filas visibles de la lista), sin ventana ni umbral.
     */
    public function porIds($idEstablecimiento, array $ids)
    {
        if ((int) $idEstablecimiento <= 0 || count($ids) === 0) {
            return array();
        }
        return $this->calcular((int) $idEstablecimiento, $ids);
    }

    /**
     * Una emergencia concreta; null si no está comprendida (RN-01, RN-15).
     */
    public function evaluarEmergencia($idEmergencia)
    {
        $items = $this->calcular(0, array((int) $idEmergencia));

        return count($items) ? $items[0] : null;
    }

    private function calcular($idEstablecimiento, $ids, $idUserAtencion = 0)
    {
        $cfg = config('control_emergencia');
        $filas = Emergencia::listarSeguimiento(
            $idEstablecimiento,
            $ids,
            $cfg['umbral_recordatorio_horas'],
            $cfg['tope_antiguedad_dias'],
            $cfg['max_prioridad'],
            $idUserAtencion
        );

        $idsFilas = array();
        foreach ($filas as $f) {
            $idsFilas[] = (int) $f->id;
        }
        // En Fase 1 no hay desbloqueos que consultar.
        $desbloqueos = $cfg['bloqueo_activo'] ? EmergenciaDesbloqueo::vigentesPorEmergencia($idsFilas) : array();

        $items = array();
        foreach ($filas as $f) {
            $id = (int) $f->id;
            $desbloqueado = isset($desbloqueos[$id]);
            $n = NivelSeguimiento::calcular($f->horas_sin_registro, $f->dias_antiguedad, $desbloqueado, $cfg);
            $referencia = Carbon::parse($f->referencia);

            $items[] = array(
                'id'                => $id,
                'paciente'          => $f->paciente,
                'id_prioridad'      => (int) $f->id_prioridad,
                'horas'             => (int) floor($f->horas_sin_registro),
                'nivel'             => $n['nivel'],
                'tope'              => $n['tope'],
                'bloqueado'         => $n['bloqueado'],
                'desbloqueado'      => $desbloqueado,
                'sin_evaluaciones'  => $f->ultimo_registro === null,
                'fecha_atencion'    => Carbon::parse($f->fecha_atencion)->format('d/m/Y H:i'),
                'ultimo_registro'   => $referencia->format('d/m/Y H:i'),
                'hora_bloqueo'      => $referencia->copy()->addHours($cfg['umbral_bloqueo_horas'])->format('d/m/Y H:i'),
            );
        }
        return $items;
    }

    private function resumen(array $items)
    {
        $r = array('n' => 0, 'bloqueados' => 0, 'pendientes' => 0, 'recordatorios' => 0);
        foreach ($items as $i) {
            if ($i['bloqueado']) {
                $r['bloqueados']++;
            } elseif ($i['nivel'] >= NivelSeguimiento::ALERTA) {
                $r['pendientes']++;
            } elseif ($i['nivel'] === NivelSeguimiento::RECORDATORIO) {
                $r['recordatorios']++;
            } else {
                continue;
            }
            $r['n']++;
        }
        return $r;
    }
}
