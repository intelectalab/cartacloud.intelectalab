<?php

return [
    'direccion_publica' => env('CARTA_URL', 'http://localhost:5195'),
    'lecturas_por_minuto' => 240,
    'envios_por_minuto' => 30,
    'enlaces_errados_por_minuto' => 20,
    'pedidos_por_confirmar_por_mesa' => 5,
    'rotacion' => [
        'dias' => 56,
        'atenciones_minimas' => 10,
        'minutos_minimos' => 5,
        'minutos_maximos' => 360,
    ],
];
