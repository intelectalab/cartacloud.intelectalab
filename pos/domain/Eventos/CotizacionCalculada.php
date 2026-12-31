<?php

declare(strict_types=1);

namespace Pos\Domain\Eventos;

final readonly class CotizacionCalculada
{
    public function __construct(
        public int $totalCent,
        public ?int $valorVentaCent,
        public int $costoCent,
    ) {}
}
