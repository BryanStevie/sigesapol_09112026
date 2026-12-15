<?php namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\UseCases\AlertaPendientes\ObtenerResumenPendientesUseCase;
use Auth;
use Cache;

/**
 * Endpoint del notificador global de pendientes.
 * La lógica (módulos, permisos, conteos) vive en ObtenerResumenPendientesUseCase;
 * aquí solo quedan sesión, caché y respuesta JSON.
 * Compatible con PHP 5.6 / Laravel 5.1.
 */
class AlertaPendientesController extends Controller
{
    // Laravel 5.1: el TTL de Cache::remember va en MINUTOS
    const CACHE_MINUTOS = 1;

    public function resumen(ObtenerResumenPendientesUseCase $useCase)
    {
        if (!Auth::check()) {
            return response()->json(array('total' => 0, 'detalle' => array()), 401);
        }

        $user = Auth::user();
        $key  = 'alerta_pendientes_' . $user->id;

        $data = Cache::remember($key, self::CACHE_MINUTOS, function () use ($useCase, $user) {
            return $useCase->execute($user);
        });

        return response()->json($data);
    }
}
