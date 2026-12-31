<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

use Pos\Domain\Costeo\ConceptoDeVenta;
use Pos\Domain\Costeo\ImporteDeVenta;
use Pos\Domain\Costeo\VentaNeta;

final readonly class SumaDeVentas
{
    public int $ventaNetaCent;

    public function __construct(
        int $consumoCent = 0,
        int $igvCent = 0,
        public int $recargoCent = 0,
        public int $propinaCent = 0,
        int $icbperCent = 0,
        int $envioCent = 0,
        public int $cuentas = 0,
        public int $unidadesMil = 0,
        public int $costoMc = 0,
        public int $ventaSinCostoCent = 0,
    ) {
        $this->ventaNetaCent = VentaNeta::calcular([
            new ImporteDeVenta(ConceptoDeVenta::Consumo, $consumoCent, $igvCent),
            new ImporteDeVenta(ConceptoDeVenta::Recargo, $recargoCent, 0),
            new ImporteDeVenta(ConceptoDeVenta::Propina, $propinaCent, 0),
            new ImporteDeVenta(ConceptoDeVenta::Icbper, $icbperCent, 0),
            new ImporteDeVenta(ConceptoDeVenta::Envio, $envioCent, 0),
        ]);
    }
}
