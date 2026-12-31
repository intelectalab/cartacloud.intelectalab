<?php

namespace Pos\Application\Autorizaciones;

enum AccionDeAutorizacion: string
{
    case Registrar = 'autorizacion.registrar';
    case FallarPin = 'autorizacion.fallar_pin';
}
