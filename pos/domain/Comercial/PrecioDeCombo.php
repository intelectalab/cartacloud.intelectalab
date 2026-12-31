<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\MotivoDeRechazo;
use Pos\Domain\Calculo\Redondeo;

final readonly class PrecioDeCombo
{
    private const int MILESIMAS_POR_UNIDAD = 1000;

    /**
     * @param  list<int>  $opcionesCent
     * @param  list<ComponenteElegido>  $componentes
     */
    public static function calcular(int $precioCent, array $opcionesCent, array $componentes): PrecioCalculado
    {
        if ($componentes === []) {
            throw new CalculoInvalido(MotivoDeRechazo::SinLineas);
        }
        self::exigirPositivos($precioCent, ...$opcionesCent);
        $extras = EnteroExacto::sumar(...$opcionesCent, ...array_map(self::extrasDe(...), $componentes));

        return new PrecioCalculado(EnteroExacto::sumar($precioCent, $extras), $extras);
    }

    private static function extrasDe(ComponenteElegido $componente): int
    {
        if ($componente->cantidadMil <= 0) {
            throw new CalculoInvalido(MotivoDeRechazo::CantidadInvalida);
        }
        self::exigirPositivos($componente->recargoCent, ...$componente->opcionesCent);
        $opciones = Redondeo::dividir(
            EnteroExacto::multiplicar(EnteroExacto::sumar(...$componente->opcionesCent), $componente->cantidadMil),
            self::MILESIMAS_POR_UNIDAD,
        );

        return EnteroExacto::sumar($componente->recargoCent, $opciones);
    }

    private static function exigirPositivos(int ...$importes): void
    {
        if (array_any($importes, fn (int $importe): bool => $importe < 0)) {
            throw new CalculoInvalido(MotivoDeRechazo::ImporteNegativo);
        }
    }
}
