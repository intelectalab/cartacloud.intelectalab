<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class CompraDeInsumo
{
    private function __construct(
        public int $precioCent,
        public int $igvCent,
        public bool $daCreditoFiscal,
        public int $costoCent,
    ) {}

    public static function registrar(
        ComprobanteDeCompra $comprobante,
        int $precioCent,
        int $igvCent,
        ?bool $daCreditoFiscal = null,
    ): self {
        CosteoInvalido::si($precioCent < 0 || $igvCent < 0, MotivoDeCosteoInvalido::ImporteNegativo);
        CosteoInvalido::si($igvCent > $precioCent, MotivoDeCosteoInvalido::IgvInvalido);
        $daCredito = $daCreditoFiscal ?? $comprobante->proponeCreditoFiscal($igvCent);

        return new self($precioCent, $igvCent, $daCredito, $daCredito ? $precioCent - $igvCent : $precioCent);
    }
}
