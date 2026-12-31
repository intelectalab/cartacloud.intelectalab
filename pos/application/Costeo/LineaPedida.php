<?php

namespace Pos\Application\Costeo;

final readonly class LineaPedida
{
    public function __construct(public int $insumoId, public int $cantidadCompraMil, public int $precioUnitCent) {}
}
