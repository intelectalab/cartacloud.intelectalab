<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\Costo;

final readonly class TotalesDeVenta
{
    public int $ventaNetaCent;

    public int $cuentas;

    public int $unidadesMil;

    public int $recargoCent;

    public int $propinaCent;

    public int $costoMc;

    public int $ventaSinCostoCent;

    public ?int $ticketCent;

    public ?int $itemsPorCuentaMil;

    public ?int $costoDeInsumosBp;

    public int $contribucionCent;

    public function __construct(SumaDeVentas $vendido = new SumaDeVentas, SumaDeVentas $devuelto = new SumaDeVentas)
    {
        $this->ventaNetaCent = EnteroExacto::sumar($vendido->ventaNetaCent, -$devuelto->ventaNetaCent);
        $this->cuentas = $vendido->cuentas - $devuelto->cuentas;
        $this->unidadesMil = EnteroExacto::sumar($vendido->unidadesMil, -$devuelto->unidadesMil);
        $this->recargoCent = EnteroExacto::sumar($vendido->recargoCent, -$devuelto->recargoCent);
        $this->propinaCent = EnteroExacto::sumar($vendido->propinaCent, -$devuelto->propinaCent);
        $this->costoMc = EnteroExacto::sumar($vendido->costoMc, -$devuelto->costoMc);
        $this->ventaSinCostoCent = EnteroExacto::sumar($vendido->ventaSinCostoCent, -$devuelto->ventaSinCostoCent);
        $this->ticketCent = Proporcion::promedio($this->ventaNetaCent, $this->cuentas);
        $this->itemsPorCuentaMil = Proporcion::promedio($this->unidadesMil, $this->cuentas);
        $this->costoDeInsumosBp = Proporcion::enPuntosBasicos(
            Costo::enCentimos($this->costoMc),
            $this->ventaNetaCent - $this->ventaSinCostoCent,
        );
        $this->contribucionCent = EnteroExacto::sumar($this->ventaNetaCent, -Costo::enCentimos($this->costoMc));
    }

    public function vacio(): bool
    {
        return $this->ventaNetaCent === 0 && $this->cuentas === 0;
    }
}
