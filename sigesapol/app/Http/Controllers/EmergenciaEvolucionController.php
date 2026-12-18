<?php

namespace App\Http\Controllers;

use App\Models\EmergenciaEvolucion;
use App\Models\Menu;
use Auth;

class EmergenciaEvolucionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function obtener_pacientes_sin_reciente_evo()
    {
        $user = Auth::user();
        if ($user->tipo_registro != 1 || $user->actualizo_passw == 0 ||
            (int) $user->id_establecimiento <= 0 ||
            !Menu::tienePermiso($user->id, ControlEmergenciaController::MENU_LISTA, 'lectura')) {
            return response()->json(array('mensaje' => 'Sin permiso.'), 403);
        }

        $pacientes = EmergenciaEvolucion::listarSinNuevaEvaluacion((int) $user->id_establecimiento);
        return response()->json($pacientes)->header('Cache-Control', 'private, no-store');
    }
}
