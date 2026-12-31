<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

final readonly class CanjeCalculado
{
    /** @param  list<int>  $descuentoPorLinea */
    public function __construct(
        public int $puntosUsados,
        public int $montoCent,
        public array $descuentoPorLinea,
        public int $porPagarCent,
    ) {}
}
