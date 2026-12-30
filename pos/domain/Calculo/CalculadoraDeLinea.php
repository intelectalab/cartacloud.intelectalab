<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class CalculadoraDeLinea
{
    private const int MILESIMAS_POR_UNIDAD = 1000;

    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    public static function calcular(LineaPorCalcular $linea): LineaCalculada
    {
        $afectacion = self::validar($linea);
        $importe = Redondeo::dividir(
            EnteroExacto::multiplicar($linea->precioUnitCent, $linea->cantidadMil),
            self::MILESIMAS_POR_UNIDAD,
        );
        if ($linea->descuentoCent > $importe) {
            throw new CalculoInvalido(MotivoDeRechazo::DescuentoExcedeImporte);
        }

        $total = $importe - $linea->descuentoCent;
        $valorVenta = $afectacion === AfectacionIgv::Gravada
            ? Redondeo::dividir(
                EnteroExacto::multiplicar($total, self::PUNTOS_BASICOS_POR_ENTERO),
                EnteroExacto::sumar(self::PUNTOS_BASICOS_POR_ENTERO, $linea->tasaBp),
            )
            : $total;

        return new LineaCalculada($total, $valorVenta, $total - $valorVenta, $afectacion);
    }

    private static function validar(LineaPorCalcular $linea): AfectacionIgv
    {
        foreach ([$linea->precioUnitCent, $linea->cantidadMil, $linea->descuentoCent, $linea->tasaBp] as $valor) {
            EnteroExacto::verificar($valor);
        }

        $afectacion = AfectacionIgv::tryFrom($linea->afectacionIgv)
            ?? throw new CalculoInvalido(MotivoDeRechazo::AfectacionDesconocida);
        if ($linea->cantidadMil <= 0) {
            throw new CalculoInvalido(MotivoDeRechazo::CantidadInvalida);
        }
        if ($linea->precioUnitCent < 0 || $linea->descuentoCent < 0) {
            throw new CalculoInvalido(MotivoDeRechazo::ImporteNegativo);
        }
        if ($afectacion === AfectacionIgv::Gravada ? $linea->tasaBp <= 0 : $linea->tasaBp !== 0) {
            throw new CalculoInvalido(MotivoDeRechazo::TasaInvalida);
        }

        return $afectacion;
    }
}
