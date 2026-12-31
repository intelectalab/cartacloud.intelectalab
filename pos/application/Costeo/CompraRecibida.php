<?php

namespace Pos\Application\Costeo;

use Pos\Domain\Costeo\ComprobanteDeCompra;

final readonly class CompraRecibida
{
    /** @param  list<LineaComprada>  $lineas */
    public function __construct(
        public int $localId,
        public int $proveedorId,
        public ComprobanteDeCompra $comprobante,
        public ?string $documento,
        public array $lineas,
        public ?int $ordenId = null,
        public ?PagoNuevo $pago = null,
    ) {}
}
