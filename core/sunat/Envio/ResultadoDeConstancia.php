<?php

namespace Core\Sunat\Envio;

enum ResultadoDeConstancia: string
{
    case Aceptado = 'aceptado';
    case Observado = 'observado';
    case Rechazado = 'rechazado';
}
