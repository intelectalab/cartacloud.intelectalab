<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\Cobro;
use Pos\Domain\Caja\Pago;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Calculo\CalculadoraDeComprobante;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\ComprobantePorCalcular;
use Pos\Domain\Calculo\EnteroExacto;

final readonly class VerificacionDeVenta
{
    /** @return list<string> */
    public static function diferencias(VentaDeclarada $venta, ?int $tasaBp, ?int $icbperMontoCent): array
    {
        return [
            ...self::enLasTasas($venta, $tasaBp),
            ...self::enElCalculo($venta, $icbperMontoCent),
            ...self::enElCobro($venta),
        ];
    }

    /** @return list<string> */
    private static function enLasTasas(VentaDeclarada $venta, ?int $tasaBp): array
    {
        $distinta = array_any($venta->lineas, fn (LineaDeclarada $linea): bool => $linea->porCalcular->afectacionIgv === AfectacionIgv::Gravada->value
            && $linea->porCalcular->tasaBp !== $tasaBp);

        return $distinta ? ['tasa'] : [];
    }

    /** @return list<string> */
    private static function enElCalculo(VentaDeclarada $venta, ?int $icbperMontoCent): array
    {
        if ($venta->lineas === []) {
            return self::nombrar(['consumo' => $venta->totales->consumoCent, 'recargo' => $venta->totales->recargoCent,
                'icbper' => $venta->totales->icbperCent, 'total' => $venta->totales->totalCent], []);
        }
        if ($venta->bolsas > 0 && $icbperMontoCent === null) {
            return ['icbper'];
        }

        try {
            $calculado = CalculadoraDeComprobante::calcular(new ComprobantePorCalcular(
                array_column($venta->lineas, 'porCalcular'), $venta->bolsas, $icbperMontoCent ?? 0, $venta->recargo,
            ));
            $esperado = [
                'consumo' => EnteroExacto::sumar(...array_column($calculado->lineas, 'totalCent')),
                'descuento' => EnteroExacto::sumar(...array_map(fn (LineaDeclarada $linea): int => $linea->porCalcular->descuentoCent, $venta->lineas)),
                'recargo' => $calculado->totalRecargoCent,
                'icbper' => $calculado->totalIcbperCent,
                'total' => $calculado->importeTotalCent,
            ];
        } catch (CalculoInvalido $error) {
            return ["calculo:{$error->motivo->value}"];
        }

        $declarado = ['consumo' => $venta->totales->consumoCent, 'descuento' => $venta->totales->descuentoCent,
            'recargo' => $venta->totales->recargoCent, 'icbper' => $venta->totales->icbperCent, 'total' => $venta->totales->totalCent];
        $lineas = [];
        foreach ($venta->lineas as $posicion => $linea) {
            $suya = $calculado->lineas[$posicion];
            if ([$linea->totalCent, $linea->valorVentaCent, $linea->igvCent] !== [$suya->totalCent, $suya->valorVentaCent, $suya->igvCent]) {
                $lineas[] = "linea:$posicion";
            }
        }

        return [...$lineas, ...self::nombrar($declarado, $esperado)];
    }

    /** @return list<string> */
    private static function enElCobro(VentaDeclarada $venta): array
    {
        if ($venta->pagos === []) {
            return $venta->totales->totalCent === 0 && $venta->totales->propinaCent === 0 ? [] : ['pagos'];
        }

        try {
            $propina = EnteroExacto::sumar(...array_map(fn (Pago $pago): int => $pago->esPropina ? $pago->montoCent : 0, $venta->pagos));
            $cobro = Cobro::calcular($venta->totales->totalCent, $venta->pagos, $venta->efectivoRecibidoCent);
        } catch (CajaInvalida|CalculoInvalido $error) {
            return ["cobro:{$error->motivo->value}"];
        }

        return self::nombrar(
            ['propina' => $venta->totales->propinaCent, 'vuelto' => $venta->vueltoCent ?? 0],
            ['propina' => $propina, 'vuelto' => $cobro->vueltoCent],
        );
    }

    /**
     * @param  array<string, int>  $declarado
     * @param  array<string, int>  $esperado
     * @return list<string>
     */
    private static function nombrar(array $declarado, array $esperado): array
    {
        return array_keys(array_filter($declarado, fn (int $valor, string $nombre): bool => $valor !== ($esperado[$nombre] ?? 0), ARRAY_FILTER_USE_BOTH));
    }
}
