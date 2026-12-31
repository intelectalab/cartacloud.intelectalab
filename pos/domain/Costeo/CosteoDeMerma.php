<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class CosteoDeMerma
{
    public static function deAlmacen(int $cantidadMil, int $costoUnitMc, CausaDeMerma $causa, ?string $detalle): int
    {
        CosteoInvalido::si(
            $causa === CausaDeMerma::Otro && trim($detalle ?? '') === '',
            MotivoDeCosteoInvalido::DetalleRequerido,
        );

        return self::costoCent($cantidadMil, $costoUnitMc);
    }

    public static function deServicio(int $cantidadMil, int $costoUnitMc, string $itemAnulacionId): int
    {
        CosteoInvalido::si(trim($itemAnulacionId) === '', MotivoDeCosteoInvalido::AnulacionRequerida);

        return self::costoCent($cantidadMil, $costoUnitMc);
    }

    private static function costoCent(int $cantidadMil, int $costoUnitMc): int
    {
        CosteoInvalido::si($cantidadMil <= 0, MotivoDeCosteoInvalido::CantidadInvalida);

        return Costo::enCentimos(Costo::deCantidad($cantidadMil, $costoUnitMc));
    }
}
