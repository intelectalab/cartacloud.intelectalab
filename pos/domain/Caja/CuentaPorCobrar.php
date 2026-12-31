<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class CuentaPorCobrar
{
    public function __construct(
        public string $ventaId,
        public ?string $mesa,
        public int $totalCent,
        public ?int $numeroPedido = null,
    ) {}
}
