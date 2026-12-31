<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class MovimientoDeCaja
{
    public function __construct(
        public TipoDeMovimiento $tipo,
        public int $montoCent,
        public string $causa,
    ) {
        CajaInvalida::siEsNegativo($montoCent);
        if ($tipo === TipoDeMovimiento::AperturaCajon && $montoCent !== 0) {
            throw new CajaInvalida(MotivoDeCaja::MontoInvalido);
        }
        if (trim($causa) === '') {
            throw new CajaInvalida(MotivoDeCaja::CausaFaltante);
        }
    }

    public function efectoEnEfectivo(): int
    {
        return $this->tipo === TipoDeMovimiento::Egreso ? -$this->montoCent : $this->montoCent;
    }
}
