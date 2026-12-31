<?php

namespace Pos\Application\Dispositivos;

enum AccionDeDispositivos: string
{
    case CrearEnlace = 'dispositivo.crear_enlace';
    case Registrar = 'dispositivo.registrar';
    case Liberar = 'dispositivo.liberar';
    case Revocar = 'dispositivo.revocar';
}
