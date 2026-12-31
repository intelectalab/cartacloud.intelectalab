<?php

return [
    'comprobante_sin_firma' => env('NODO_COMPROBANTE_SIN_FIRMA', 'permitido'),
    'origenes_del_pos' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('POS_ORIGENES', 'http://localhost:5191'))))),
    'minutos_de_enlace' => 15,
    'segundos_encendido' => 60,
    'segundos_para_probar' => 120,
];
