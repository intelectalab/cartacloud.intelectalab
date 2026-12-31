<?php

namespace Pos\Application\Comprobantes;

use Pos\Domain\Comprobantes\Devolucion;
use Pos\Domain\Comprobantes\LineaPorDevolver;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\Detalle;

final readonly class EscribirComprobante
{
    private const string SIN_IMPUESTO = '30';

    /** @param  array<int, int>  $cantidades */
    public static function devolucion(Comprobante $original, array $cantidades = []): Devolucion
    {
        $notas = $original->notas()->get(['id', 'total_recargo_cent']);
        $devueltas = Detalle::query()->whereIn('comprobante_id', $notas->pluck('id'))->whereNotNull('origen_orden')->get()->groupBy('origen_orden');
        $lineas = [];
        foreach ($original->lineas()->reject(fn (Detalle $linea): bool => $linea->es_recargo_consumo) as $linea) {
            $antes = $devueltas->get($linea->orden);
            $lineas[] = new LineaPorDevolver(
                $linea->orden, $linea->cantidad_mil, $linea->valor_venta_cent, $linea->igv_cent, $linea->tasa_bp,
                (int) $antes?->sum('cantidad_mil'), (int) $antes?->sum('valor_venta_cent'), (int) $antes?->sum('igv_cent'),
            );
        }

        return Devolucion::de($lineas, $cantidades, $original->total_recargo_cent, (int) $notas->sum('total_recargo_cent'), $original->total_icbper_cent);
    }

    /** @param  array<string, mixed>  $datos */
    public static function nota(Comprobante $original, Devolucion $devolucion, array $datos): Comprobante
    {
        $lineas = $original->lineas()->keyBy('orden');
        $totales = ['10' => 0, '20' => 0, '30' => 0];
        $igvCent = 0;
        $detalle = [];
        foreach ($devolucion->lineas as $devuelta) {
            $linea = $lineas->get($devuelta->orden) ?? $original->lineas()->firstOrFail();
            $totales[$linea->afectacion_igv] += $devuelta->valorVentaCent;
            $igvCent += $devuelta->igvCent;
            $detalle[] = [
                ...$linea->only(['descripcion', 'unidad', 'precio_unit_cent', 'tasa_bp', 'afectacion_igv']),
                'cantidad_mil' => $devuelta->cantidadMil, 'valor_venta_cent' => $devuelta->valorVentaCent, 'igv_cent' => $devuelta->igvCent,
                'origen_orden' => $devuelta->orden, 'icbper_bolsas' => $devolucion->icbperCent > 0 ? $linea->icbper_bolsas : null,
            ];
        }
        if ($devolucion->recargoCent > 0) {
            $detalle[] = [
                'descripcion' => 'Recargo al consumo', 'cantidad_mil' => 1000, 'unidad' => 'NIU', 'precio_unit_cent' => $devolucion->recargoCent,
                'valor_venta_cent' => $devolucion->recargoCent, 'igv_cent' => 0, 'tasa_bp' => 0, 'afectacion_igv' => self::SIN_IMPUESTO, 'es_recargo_consumo' => true,
            ];
        }

        return self::guardar([
            ...$original->only([
                'local_id', 'venta_id', 'dia_operativo', 'cliente_tipo_doc', 'cliente_num_doc', 'cliente_nombre', 'cliente_direccion', 'regimen_igv',
            ]),
            'tipo' => Comprobante::NOTA_DE_CREDITO, 'modifica_id' => $original->id,
            'total_gravado_cent' => $totales['10'], 'total_exonerado_cent' => $totales['20'], 'total_inafecto_cent' => $totales['30'],
            'total_igv_cent' => $igvCent, 'total_icbper_cent' => $devolucion->icbperCent, 'total_recargo_cent' => $devolucion->recargoCent,
            'importe_total_cent' => array_sum($totales) + $igvCent + $devolucion->icbperCent + $devolucion->recargoCent, ...$datos,
        ], $detalle);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<array<string, mixed>>  $detalle
     */
    public static function guardar(array $datos, array $detalle): Comprobante
    {
        $comprobante = Comprobante::query()->create($datos);
        foreach ($detalle as $posicion => $linea) {
            Detalle::query()->create([...$linea, 'comprobante_id' => $comprobante->id, 'orden' => $posicion + 1]);
        }

        return $comprobante;
    }
}
