<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum FormaDePagoAProveedor: string
{
    case Efectivo = 'efectivo';
    case Tarjeta = 'tarjeta';
    case Yape = 'yape';
    case Plin = 'plin';
    case Transferencia = 'transferencia';
}
