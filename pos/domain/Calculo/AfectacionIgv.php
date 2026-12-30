<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

enum AfectacionIgv: string
{
    case Gravada = '10';
    case Exonerada = '20';
    case Inafecta = '30';
}
