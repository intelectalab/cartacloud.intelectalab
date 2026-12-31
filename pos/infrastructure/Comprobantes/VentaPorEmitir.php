<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use LogicException;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final class VentaPorEmitir
{
    /** @return array{detalle: list<array<string, mixed>>, totales: array<string, int|string>} */
    public static function leer(VentaRecibida $venta): array
    {
        $lineas = DB::table('venta_detalle')->where('tenant_id', Tenancy::actual())->where('venta_id', $venta->id)->where('dia_operativo', $venta->dia_operativo)
            ->whereNull('anulado_en')->where('es_cortesia', false)->where('total_cent', '>', 0)->orderBy('agregado_en')->orderBy('id')->get();
        $fecha = new Comprobante(['emitido_en' => $venta->cobrada_en])->fecha();
        $tasas = TasasDeLaEmpresa::en($fecha);
        $icbperCent = (int) $venta->getAttribute('icbper_cent');
        $recargoCent = (int) $venta->getAttribute('recargo_cent');
        $bolsas = self::bolsas($icbperCent, $tasas['icbper_monto_cent']);
        $totales = array_fill_keys(array_column(AfectacionIgv::cases(), 'value'), 0);
        $igvCent = 0;
        $detalle = [];
        foreach ($lineas as $posicion => $linea) {
            $totales[$linea->afectacion_igv] += (int) $linea->valor_venta_cent;
            $igvCent += (int) $linea->igv_cent;
            $detalle[] = [
                'descripcion' => $linea->nombre, 'cantidad_mil' => $linea->cantidad_mil, 'unidad' => 'NIU', 'precio_unit_cent' => $linea->precio_unit_cent,
                'valor_venta_cent' => $linea->valor_venta_cent, 'igv_cent' => $linea->igv_cent, 'tasa_bp' => $linea->tasa_bp, 'afectacion_igv' => $linea->afectacion_igv,
                'icbper_bolsas' => $posicion === 0 && $bolsas > 0 ? $bolsas : null,
            ];
        }

        return ['detalle' => $detalle, 'totales' => [
            'total_gravado_cent' => $totales[AfectacionIgv::Gravada->value], 'total_exonerado_cent' => $totales[AfectacionIgv::Exonerada->value],
            'total_inafecto_cent' => $totales[AfectacionIgv::Inafecta->value], 'total_igv_cent' => $igvCent,
            'total_icbper_cent' => $icbperCent, 'total_recargo_cent' => $recargoCent,
            'importe_total_cent' => array_sum($totales) + $igvCent + $icbperCent + $recargoCent,
            'regimen_igv' => $tasas['regimen'] ?? throw new LogicException('La empresa vendió sin régimen de IGV.'),
        ]];
    }

    private static function bolsas(int $icbperCent, ?int $montoCent): int
    {
        return $icbperCent > 0 && $montoCent !== null && $montoCent > 0 ? intdiv($icbperCent, $montoCent) : 0;
    }
}
