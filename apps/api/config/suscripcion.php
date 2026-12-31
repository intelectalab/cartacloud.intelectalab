<?php

return [
    'siempre_permitidas' => [
        'v1/sesion/*',
        'v1/turnos/{turno}/cierre',
        'v1/turnos/{turno}/autorizaciones*',
        'v1/exportaciones*',
    ],
    'dias_sin_facturar' => 3,
];
