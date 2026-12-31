<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

enum TipoDeMarcacion: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
}
