<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class ImpedimentosPrevios
{
    /**
     * @param  list<ImpedimentoDeCierre>  $impedimentos
     * @param  list<CuentaPorCobrar>  $cuentasPorCobrar
     */
    public function __construct(
        public array $impedimentos,
        public array $cuentasPorCobrar,
        public int $colaPendiente,
    ) {}
}
