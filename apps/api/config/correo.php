<?php

return [
    'api' => 'https://api.elasticemail.com/v5/emails/transactional',
    'smtp' => 'smtp.elasticemail.com',
    'segundos_de_conexion' => 5,
    'segundos_por_intento' => 20,
    'esperas_en_minutos' => [1, 5, 15, 60, 180],
    'por_vuelta' => 50,
];
