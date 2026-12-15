<?php namespace App\Models;

use DB;
use Illuminate\Database\Eloquent\Model;

class EmergenciaDesbloqueo extends Model
{
    const SOLICITADO = 1;
    const AUTORIZADO = 2;
    const RECHAZADO  = 3;
    const CONSUMIDO  = 4;

    protected $table = 'emergencia_desbloqueos';
    public $timestamps = false;

    /**
     * Desbloqueos vigentes, indexados por id de emergencia.
     */
    public static function vigentesPorEmergencia(array $ids)
    {
        if (count($ids) === 0) {
            return array();
        }
        $filas = self::whereIn('id_emergencia', $ids)
            ->where('estado', self::AUTORIZADO)
            ->where('vigente_hasta', '>', DB::raw('localtimestamp'))
            ->get();

        $out = array();
        foreach ($filas as $f) {
            $out[(int) $f->id_emergencia] = $f;
        }
        return $out;
    }

    /**
     * Solicitudes pendientes del establecimiento (bandeja del jefe de guardia).
     */
    public static function pendientesPorEstablecimiento($idEstablecimiento)
    {
        return DB::select("
            SELECT d.id, d.id_emergencia, d.motivo_solicitud,
                   to_char(d.fecha_solicitud, 'DD/MM/YYYY HH24:MI') AS fecha_solicitud,
                   u.name AS solicitante
              FROM emergencia_desbloqueos d
              JOIN emergencias e ON e.id = d.id_emergencia
              JOIN users u ON u.id = d.id_user_solicita
             WHERE e.id_establecimiento = ?
               AND d.estado = ?
             ORDER BY d.fecha_solicitud
        ", array((int) $idEstablecimiento, self::SOLICITADO));
    }
}
