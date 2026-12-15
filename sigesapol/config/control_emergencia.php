<?php

// Parámetros del RF-AUD-01 (sección 7).
return array(
    'umbral_recordatorio_horas'  => (int) env('EMERGENCIA_UMBRAL_RECORDATORIO', 12),
    'umbral_alerta_horas'        => (int) env('EMERGENCIA_UMBRAL_ALERTA', 24),
    'umbral_bloqueo_horas'       => (int) env('EMERGENCIA_UMBRAL_BLOQUEO', 48),
    'tope_antiguedad_dias'       => (int) env('EMERGENCIA_TOPE_DIAS', 30),
    'consulta_minutos'           => (int) env('EMERGENCIA_CONSULTA_MINUTOS', 10),
    'reaparicion_cuadro_minutos' => (int) env('EMERGENCIA_REAPARICION_MINUTOS', 30),
    'vigencia_desbloqueo_horas'  => (int) env('EMERGENCIA_VIGENCIA_DESBLOQUEO', 24),
    'max_prioridad'              => (int) env('EMERGENCIA_MAX_PRIORIDAD', 3),
    // Fase 2: bloqueo, tope, desbloqueo y alta de regularización.
    'bloqueo_activo'             => (bool) env('EMERGENCIA_BLOQUEO_ACTIVO', false),
);
