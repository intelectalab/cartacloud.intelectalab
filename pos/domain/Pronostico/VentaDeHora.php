<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

final readonly class VentaDeHora
{
    public function __construct(
        public string $dia,
        public int $hora,
        public int $ventaNetaCent,
        public int $cuentas,
    ) {}
}
