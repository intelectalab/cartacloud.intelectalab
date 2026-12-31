<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

enum TipoDePromocion: string
{
    case Porcentaje = 'porcentaje';
    case Monto = 'monto';
    case LlevaPaga = 'nxm';
    case PrecioFijo = 'precio_fijo';
}
