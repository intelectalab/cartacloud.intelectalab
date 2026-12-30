<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

enum BaseDeRecargo: string
{
    case ConIgv = 'con_igv';
    case SinIgv = 'sin_igv';
}
