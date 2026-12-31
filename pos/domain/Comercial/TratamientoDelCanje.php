<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

enum TratamientoDelCanje: string
{
    case Descuento = 'descuento';
    case Pago = 'pago';
}
