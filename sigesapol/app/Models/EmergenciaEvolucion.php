<?php

namespace App\Models;

use DB;

class EmergenciaEvolucion
{
    public static function listarSinNuevaEvaluacion($idEstablecimiento)
    {
        // La alerta incluye desde 12 hasta 72 horas, incluidos los pacientes bloqueados.
        return DB::select(
            'SELECT * FROM public.sp_listar_alertas_emergencia_12a48h(?, ?, ?)',
            array($idEstablecimiento, 12, 72)
        );
    }
}
