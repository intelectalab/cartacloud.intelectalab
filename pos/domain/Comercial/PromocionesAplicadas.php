<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

final readonly class PromocionesAplicadas
{
    /**
     * @param  array<int, int>  $porPromocion
     * @param  list<int|null>  $promocionPorLinea
     * @param  list<int>  $descuentoPorLinea
     */
    public function __construct(
        public array $porPromocion,
        public array $promocionPorLinea,
        public array $descuentoPorLinea,
    ) {}
}
