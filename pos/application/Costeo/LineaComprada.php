<?php

namespace Pos\Application\Costeo;

final readonly class LineaComprada
{
    public function __construct(
        public int $insumoId,
        public int $cantidadCompraMil,
        public int $precioUnitCent,
        public int $igvUnitCent,
        public ?bool $daCreditoFiscal = null,
    ) {}
}
