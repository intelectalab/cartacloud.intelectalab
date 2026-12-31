<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum ComprobanteDeCompra: string
{
    case Factura = 'factura';
    case Boleta = 'boleta';
    case SinComprobante = 'sin_comprobante';

    public function proponeCreditoFiscal(int $igvCent): bool
    {
        return $this === self::Factura && $igvCent > 0;
    }
}
