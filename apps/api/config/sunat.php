<?php

$ambientes = [
    'pruebas' => [
        'envio' => 'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService',
        'consulta' => null,
    ],
    'produccion' => [
        'envio' => 'https://e-factura.sunat.gob.pe/ol-ti-itcpfegem/billService',
        'consulta' => 'https://e-factura.sunat.gob.pe/ol-it-wsconscpegem/billConsultService',
    ],
];

return [
    'ambiente' => env('SUNAT_AMBIENTE'),
    'ambientes' => $ambientes,
    'segundos_de_conexion' => 10,
    'segundos_en_total' => 45,
    'documentos_por_vuelta' => 100,
    'segundos_de_reserva' => 300,
    'segundos_entre_intentos' => 60,
    'espera_maxima' => 3600,
    'intentos_como_maximo' => 100,
    'dias_para_enviar' => 3,
    'dias_para_dar_de_baja' => 7,
    'horas_de_alerta' => 12,
    'dias_de_aviso_de_vencimiento' => 30,
    'hora_del_resumen' => '03:00',
    'codigo_del_recargo' => '46',
    'documento_sin_cliente' => '-',
    'nombre_sin_cliente' => 'CLIENTES VARIOS',
    'series_de_notas_del_equipo' => ['01' => 'FC', '03' => 'BC'],
    'series_del_panel' => ['01' => 'FP', '03' => 'BP'],
    'series_de_notas_del_panel' => ['01' => 'FN', '03' => 'BN'],
];
