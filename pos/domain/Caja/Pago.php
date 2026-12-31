<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class Pago
{
    public function __construct(
        public FormaDePago $forma,
        public int $montoCent,
        public bool $esPropina = false,
    ) {
        if ($montoCent <= 0) {
            throw new CajaInvalida(MotivoDeCaja::MontoInvalido);
        }
        if ($esPropina && $forma === FormaDePago::Cortesia) {
            throw new CajaInvalida(MotivoDeCaja::PropinaConCortesia);
        }
    }
}
