<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

final readonly class VentaPrevista
{
    public int $ventaNetaCent;

    public int $cuentas;

    /** @param  list<VentaDeHora>  $franjas */
    public function __construct(
        public string $dia,
        public array $franjas,
        public bool $feriadoSinComparacion = false,
    ) {
        $this->ventaNetaCent = array_sum(array_column($franjas, 'ventaNetaCent'));
        $this->cuentas = array_sum(array_column($franjas, 'cuentas'));
    }
}
