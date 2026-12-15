<?php

namespace App\UseCases\ControlEmergencia;

/**
 * Cálculo único del nivel de seguimiento (RF-AUD-01, RN-03, RN-05, RN-09).
 * Puro: sin BD, sesión ni reloj. Compatible con PHP 5.6.
 */
class NivelSeguimiento
{
    const NORMAL       = 0;
    const RECORDATORIO = 1;
    const ALERTA       = 2;
    const CRITICO      = 3;

    /**
     * @param  float $horas        Horas sin registro
     * @param  float $diasAtencion Días desde el inicio de la atención
     * @param  bool  $desbloqueado Tiene un desbloqueo vigente
     * @param  array $cfg          config('control_emergencia')
     * @return array array('nivel' => int, 'tope' => bool, 'bloqueado' => bool)
     */
    public static function calcular($horas, $diasAtencion, $desbloqueado, array $cfg)
    {
        $nivel = self::NORMAL;
        if ($horas >= $cfg['umbral_bloqueo_horas']) {
            $nivel = self::CRITICO;
        } elseif ($horas >= $cfg['umbral_alerta_horas']) {
            $nivel = self::ALERTA;
        } elseif ($horas >= $cfg['umbral_recordatorio_horas']) {
            $nivel = self::RECORDATORIO;
        }

        $activo = !empty($cfg['bloqueo_activo']);
        $tope = $activo && $diasAtencion > $cfg['tope_antiguedad_dias'];
        // El tope no admite desbloqueo.
        $bloqueado = $tope || ($activo && $nivel === self::CRITICO && !$desbloqueado);

        return array('nivel' => $nivel, 'tope' => $tope, 'bloqueado' => $bloqueado);
    }
}
