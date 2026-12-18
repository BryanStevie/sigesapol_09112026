<?php

namespace App\Models;

use DB;

class EmergenciaEvolucion
{
    public static function listarSinNuevaEvaluacion($idEstablecimiento)
    {
        // Desde las 12 horas inclusive. A las 48 h continúa el seguimiento por fila.
        return DB::select(
            'SELECT * FROM public.sp_listar_alertas_emergencia_12a48h(?, ?, ?)',
            array($idEstablecimiento, 12, 48)
        );
    }
}
