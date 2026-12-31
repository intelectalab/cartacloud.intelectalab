<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

enum EstadoDelTurno: string
{
    case Abierto = 'abierto';
    case CerradoLocal = 'cerrado_local';
    case Cerrado = 'cerrado';
}
