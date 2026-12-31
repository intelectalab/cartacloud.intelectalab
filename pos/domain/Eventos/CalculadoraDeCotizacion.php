<?php

declare(strict_types=1);

namespace Pos\Domain\Eventos;

use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Calculo\CalculadoraDeLinea;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\LineaCalculada;
use Pos\Domain\Calculo\LineaPorCalcular;
use Pos\Domain\Costeo\Costo;

final readonly class CalculadoraDeCotizacion
{
    private const int UNA_UNIDAD_MIL = 1000;

    /**
     * @param  list<LineaCotizada>  $lineas
     * @param  list<CargoCotizado>  $cargos
     */
    public static function calcular(array $lineas, array $cargos, ?int $tasaBp): CotizacionCalculada
    {
        $importes = [
            ...array_map(fn (LineaCotizada $linea): LineaCalculada => self::importe($linea, $tasaBp), $lineas),
            ...array_map(fn (CargoCotizado $cargo): LineaCalculada => self::importe(
                new LineaCotizada($cargo->montoCent, self::UNA_UNIDAD_MIL, AfectacionIgv::Gravada->value, null),
                $tasaBp,
            ), $cargos),
        ];
        $costoMc = EnteroExacto::sumar(...array_map(
            fn (LineaCotizada $linea): int => Costo::deCantidad($linea->cantidadMil, $linea->costoUnitMc ?? 0),
            $lineas,
        ));

        return new CotizacionCalculada(
            EnteroExacto::sumar(...array_map(fn (LineaCalculada $importe): int => $importe->totalCent, $importes)),
            $tasaBp === null ? null : EnteroExacto::sumar(...array_map(fn (LineaCalculada $importe): int => $importe->valorVentaCent, $importes)),
            EnteroExacto::sumar(Costo::enCentimos($costoMc), ...array_map(fn (CargoCotizado $cargo): int => $cargo->costoCent, $cargos)),
        );
    }

    public static function importe(LineaCotizada $linea, ?int $tasaBp): LineaCalculada
    {
        $gravada = $linea->afectacionIgv === AfectacionIgv::Gravada->value;

        return CalculadoraDeLinea::calcular(new LineaPorCalcular(
            $linea->precioUnitCent,
            $linea->cantidadMil,
            0,
            $gravada && $tasaBp === null ? AfectacionIgv::Inafecta->value : $linea->afectacionIgv,
            $gravada ? $tasaBp ?? 0 : 0,
        ));
    }
}
