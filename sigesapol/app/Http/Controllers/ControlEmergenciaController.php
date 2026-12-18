<?php namespace App\Http\Controllers;

use App\Models\EmergenciaDesbloqueo;
use App\Models\Menu;
use App\UseCases\ControlEmergencia\GestionarDesbloqueoUseCase;
use App\UseCases\ControlEmergencia\ObtenerSeguimientoEmergenciaUseCase;
use App\UseCases\ControlEmergencia\RegistrarAltaRegularizacionUseCase;
use Auth;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Session;

/**
 * RF-AUD-01. La lógica vive en app/UseCases/ControlEmergencia.
 */
class ControlEmergenciaController extends Controller
{
    const MENU_LISTA      = '/all_pacientes_evaluaciones_by_emergencia';
    const MENU_DESBLOQUEO = '/emergencia/desbloqueos';

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function seguimiento(Request $request, ObtenerSeguimientoEmergenciaUseCase $useCase)
    {
        $user = Auth::user();
        if (!Menu::tienePermiso($user->id, self::MENU_LISTA, 'lectura')) {
            return response()->json(array('mensaje' => 'Sin permiso.'), 403);
        }

        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->input('ids')))), 0, 500);
        $data = $request->input('solo_filas') == 1 ? array() : $useCase->listar($user);
        $data['filas'] = $useCase->porIds($user->id_establecimiento, $ids);

        return response()->json($data);
    }

    public function solicitarDesbloqueo(Request $request, GestionarDesbloqueoUseCase $useCase)
    {
        $user = Auth::user();
        if (!$this->puedeRegistrar($user)) {
            return response()->json(array('mensaje' => 'Sin permiso.'), 403);
        }
        try {
            $useCase->solicitar($user, (int) $request->input('id_emergencia'), $request->input('motivo'));
        } catch (\DomainException $e) {
            return response()->json(array('mensaje' => $e->getMessage()), 422);
        }
        return response()->json(array('mensaje' => 'Solicitud enviada al jefe de guardia.'));
    }

    public function desbloqueos()
    {
        $user = Auth::user();
        if (!Menu::tienePermiso($user->id, self::MENU_DESBLOQUEO, 'lectura')) {
            return redirect('/inicio')->withFlashSuccess('No tiene Permiso para ingresar a la url ingresada');
        }

        return view('frontend.emergencia.desbloqueos', array(
            'solicitudes' => EmergenciaDesbloqueo::pendientesPorEstablecimiento($user->id_establecimiento),
            'puedeAutorizar' => Menu::tienePermiso($user->id, self::MENU_DESBLOQUEO, 'crear'),
        ));
    }

    public function autorizarDesbloqueo(Request $request, GestionarDesbloqueoUseCase $useCase)
    {
        $user = Auth::user();
        if (!Menu::tienePermiso($user->id, self::MENU_DESBLOQUEO, 'crear')) {
            return redirect(self::MENU_DESBLOQUEO)->withErrors(array('No tiene permiso para autorizar.'));
        }
        try {
            $useCase->autorizar($user, (int) $request->input('id'), $request->input('motivo'));
        } catch (\DomainException $e) {
            return redirect(self::MENU_DESBLOQUEO)->withErrors(array($e->getMessage()));
        }
        Session::flash('flash_message', 'Desbloqueo autorizado.');

        return redirect(self::MENU_DESBLOQUEO);
    }

    public function formularioAltaRegularizacion($id, RegistrarAltaRegularizacionUseCase $useCase)
    {
        $user = Auth::user();
        if (!$this->puedeRegistrar($user)) {
            return redirect(self::MENU_LISTA)->withErrors(array('No tiene permiso para registrar altas.'));
        }
        try {
            $item = $useCase->datos($user, (int) $id);
        } catch (\DomainException $e) {
            return redirect(self::MENU_LISTA)->withErrors(array($e->getMessage()));
        }
        return view('frontend.emergencia.alta_regularizacion', compact('item'));
    }

    public function guardarAltaRegularizacion($id, Request $request, RegistrarAltaRegularizacionUseCase $useCase)
    {
        $user = Auth::user();
        if (!$this->puedeRegistrar($user)) {
            return redirect(self::MENU_LISTA)->withErrors(array('No tiene permiso para registrar altas.'));
        }
        try {
            $useCase->execute($user, (int) $id, $request->input('fecha'), $request->input('hora'), $request->input('motivo'));
        } catch (\DomainException $e) {
            return redirect('/emergencia/alta_regularizacion/' . (int) $id)->withInput()->withErrors(array($e->getMessage()));
        } catch (Exception $e) {
            Log::error('Alta de regularizacion de emergencia ' . (int) $id . ': ' . $e->getMessage());
            return redirect('/emergencia/alta_regularizacion/' . (int) $id)->withInput()->withErrors(array('No se pudo registrar el alta.'));
        }
        Session::flash('flash_message', 'Alta de regularización registrada.');

        return redirect(self::MENU_LISTA);
    }

    // Médico con permiso de crear en la Lista de Evaluaciones (sección 8).
    private function puedeRegistrar($user)
    {
        return $user->tipo_registro == 1 && Menu::tienePermiso($user->id, self::MENU_LISTA, 'crear');
    }
}
