<?php

namespace Pos\Application\Costeo;

final readonly class OrdenPedida
{
    /** @param  non-empty-list<LineaPedida>  $lineas */
    public function __construct(
        public int $proveedorId,
        public ?string $entregaEn,
        public ?string $nota,
        public array $lineas,
    ) {}
}
