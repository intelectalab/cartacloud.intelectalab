<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

enum TipoDeMovimiento: string
{
    case Ingreso = 'ingreso';
    case Egreso = 'egreso';
    case AperturaCajon = 'apertura_cajon';
}
