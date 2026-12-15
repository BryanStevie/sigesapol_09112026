<?php

use App\UseCases\ControlEmergencia\NivelSeguimiento;

class NivelSeguimientoTest extends PHPUnit_Framework_TestCase
{
    private function cfg($bloqueo = true)
    {
        return array(
            'umbral_recordatorio_horas' => 12, 'umbral_alerta_horas' => 24,
            'umbral_bloqueo_horas' => 48, 'tope_antiguedad_dias' => 30,
            'bloqueo_activo' => $bloqueo,
        );
    }

    private function calcular($horas, $dias = 1, $desbloqueado = false, $bloqueo = true)
    {
        return NivelSeguimiento::calcular($horas, $dias, $desbloqueado, $this->cfg($bloqueo));
    }

    public function testLimitesDeNivel()
    {
        $casos = array(
            array(11 + 59 / 60, 0), array(12, 1), array(12 + 1 / 60, 1), array(23.99, 1),
            array(24, 2), array(47 + 59 / 60, 2), array(48, 3),
        );
        foreach ($casos as $c) {
            $r = $this->calcular($c[0]);
            $this->assertSame($c[1], $r['nivel'], $c[0] . ' h');
            $this->assertSame($c[1] === 3, $r['bloqueado'], $c[0] . ' h');
        }
    }

    public function testDesbloqueoLevantaElBloqueoPeroNoElTope()
    {
        $r = $this->calcular(52, 3, true);
        $this->assertFalse($r['bloqueado']);

        $r = $this->calcular(52, 31, true);
        $this->assertTrue($r['tope']);
        $this->assertTrue($r['bloqueado']);
    }

    public function testTopeSoloPasadosLosTreintaDias()
    {
        $r = $this->calcular(1, 30);
        $this->assertFalse($r['tope']);

        $r = $this->calcular(1, 30.01);
        $this->assertTrue($r['bloqueado']);
    }

    public function testConBloqueoApagadoSoloAlerta()
    {
        $r = $this->calcular(100, 400, false, false);
        $this->assertSame(3, $r['nivel']);
        $this->assertFalse($r['tope']);
        $this->assertFalse($r['bloqueado']);
    }
}
