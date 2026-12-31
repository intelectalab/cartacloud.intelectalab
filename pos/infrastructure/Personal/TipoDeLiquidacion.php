<?php

namespace Pos\Infrastructure\Personal;

enum TipoDeLiquidacion: string
{
    case Propina = 'propina';
    case Recargo = 'recargo_consumo';
}
