<?php

namespace Tests\Calculo;

use Pos\Domain\Calculo\BaseDeRecargo;
use Pos\Domain\Calculo\CalculadoraDeComprobante;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\ComprobantePorCalcular;
use Pos\Domain\Calculo\DivisionDeCuenta;
use Pos\Domain\Calculo\LineaCalculada;
use Pos\Domain\Calculo\LineaPorCalcular;
use Pos\Domain\Calculo\Recargo;

final class AdaptadorDeCasos
{
    public static function resolver(array $caso): array
    {
        try {
            return ['esperado' => match ($caso['operacion']) {
                'comprobante' => self::comprobante($caso['entrada']),
                'division' => ['partes_cent' => DivisionDeCuenta::enPartes($caso['entrada']['total_cent'], $caso['entrada']['partes'])],
            }];
        } catch (CalculoInvalido $error) {
            return ['rechazo' => $error->motivo->value];
        }
    }

    private static function comprobante(array $entrada): array
    {
        $recargo = $entrada['recargo'];
        $calculado = CalculadoraDeComprobante::calcular(new ComprobantePorCalcular(
            array_map(fn (array $linea) => new LineaPorCalcular(
                $linea['precio_unit_cent'],
                $linea['cantidad_mil'],
                $linea['descuento_cent'],
                $linea['afectacion_igv'],
                $linea['tasa_bp'],
            ), $entrada['lineas']),
            $entrada['bolsas'],
            $entrada['icbper_monto_cent'],
            $recargo === null ? null : new Recargo(BaseDeRecargo::from($recargo['base']), $recargo['bp']),
        ));

        return [
            'lineas' => array_map(fn (LineaCalculada $linea) => [
                'total_cent' => $linea->totalCent,
                'valor_venta_cent' => $linea->valorVentaCent,
                'igv_cent' => $linea->igvCent,
            ], $calculado->lineas),
            'totales' => [
                'total_gravado_cent' => $calculado->totalGravadoCent,
                'total_exonerado_cent' => $calculado->totalExoneradoCent,
                'total_inafecto_cent' => $calculado->totalInafectoCent,
                'total_igv_cent' => $calculado->totalIgvCent,
                'total_icbper_cent' => $calculado->totalIcbperCent,
                'total_recargo_cent' => $calculado->totalRecargoCent,
                'importe_total_cent' => $calculado->importeTotalCent,
            ],
        ];
    }
}
