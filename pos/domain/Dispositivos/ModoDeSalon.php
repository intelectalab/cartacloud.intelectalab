<?php

declare(strict_types=1);

namespace Pos\Domain\Dispositivos;

enum ModoDeSalon: string
{
    case Mozo = 'mozo';
    case Cocina = 'cocina';
}
