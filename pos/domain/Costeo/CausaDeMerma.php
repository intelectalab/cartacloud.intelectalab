<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum CausaDeMerma: string
{
    case Vencimiento = 'vencimiento';
    case Dano = 'dano';
    case Robo = 'robo';
    case Otro = 'otro';
}
