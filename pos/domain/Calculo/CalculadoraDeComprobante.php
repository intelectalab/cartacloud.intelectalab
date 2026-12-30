<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class CalculadoraDeComprobante
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    public static function calcular(ComprobantePorCalcular $comprobante): ComprobanteCalculado
    {
        self::validar($comprobante);
        $lineas = array_map(CalculadoraDeLinea::calcular(...), $comprobante->lineas);

        $consumo = EnteroExacto::sumar(...array_map(fn (LineaCalculada $linea) => $linea->totalCent, $lineas));
        $igv = EnteroExacto::sumar(...array_map(fn (LineaCalculada $linea) => $linea->igvCent, $lineas));
        $icbper = EnteroExacto::multiplicar($comprobante->bolsas, $comprobante->icbperMontoCent);
        $recargo = self::recargo($comprobante->recargo, $consumo, $consumo - $igv);

        return new ComprobanteCalculado(
            $lineas,
            self::valorVentaPor(AfectacionIgv::Gravada, $lineas),
            self::valorVentaPor(AfectacionIgv::Exonerada, $lineas),
            self::valorVentaPor(AfectacionIgv::Inafecta, $lineas),
            $igv,
            $icbper,
            $recargo,
            EnteroExacto::sumar($consumo, $icbper, $recargo),
        );
    }

    private static function validar(ComprobantePorCalcular $comprobante): void
    {
        if ($comprobante->lineas === []) {
            throw new CalculoInvalido(MotivoDeRechazo::SinLineas);
        }

        $valores = [$comprobante->bolsas, $comprobante->icbperMontoCent, $comprobante->recargo->bp ?? 0];
        foreach ($valores as $valor) {
            EnteroExacto::verificar($valor);
        }
        if (min($valores) < 0) {
            throw new CalculoInvalido(MotivoDeRechazo::ImporteNegativo);
        }
    }

    private static function recargo(?Recargo $recargo, int $conIgv, int $sinIgv): int
    {
        if ($recargo === null) {
            return 0;
        }

        $base = match ($recargo->base) {
            BaseDeRecargo::ConIgv => $conIgv,
            BaseDeRecargo::SinIgv => $sinIgv,
        };

        return Redondeo::dividir(EnteroExacto::multiplicar($base, $recargo->bp), self::PUNTOS_BASICOS_POR_ENTERO);
    }

    /** @param  list<LineaCalculada>  $lineas */
    private static function valorVentaPor(AfectacionIgv $afectacion, array $lineas): int
    {
        return EnteroExacto::sumar(...array_map(
            fn (LineaCalculada $linea) => $linea->afectacion === $afectacion ? $linea->valorVentaCent : 0,
            $lineas,
        ));
    }
}
