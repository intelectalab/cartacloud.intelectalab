<?php

return [
    'direccion_del_panel' => env('PANEL_URL', 'http://localhost:5190'),
    'direccion_del_panel_interno' => env('PANEL_INTERNO_URL', 'http://localhost:5194'),
    'segundo_factor_interno_obligatorio' => true,
    'horas_de_sesion' => 12,
    'horas_de_enlace' => 48,
    'minutos_de_bloqueo' => 5,
    'intentos_de_pin' => 5,
    'intentos_por_correo_y_equipo' => 5,
    'intentos_por_correo' => 30,
    'intentos_por_equipo' => 60,
];
