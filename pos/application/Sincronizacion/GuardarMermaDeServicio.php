<?php

namespace Pos\Application\Sincronizacion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Sincronizacion\LineaRecibida;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class GuardarMermaDeServicio implements Manejador
{
    public function __construct(private MermaDeServicio $merma) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'merma_id' => ['required', 'uuid'],
            'anulacion_id' => ['required', 'uuid'],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);
        $anulaciones = DB::table('item_anulacion')->where('tenant_id', Tenancy::actual())
            ->where('local_id', $operacion->dispositivo->local_id)->where('id', $datos['anulacion_id']);
        $anulacion = (clone $anulaciones)->lockForUpdate()->first()
            ?? throw OperacionRechazada::porDatos(['anulacion_id' => 'No encontramos el plato anulado.']);
        if ($anulacion->genera_merma) {
            throw new OperacionRechazada(MotivoDeRechazo::YaRegistrado);
        }
        $linea = LineaRecibida::query()->whereKey($anulacion->venta_detalle_id)->firstOrFail();
        $venta = VentaRecibida::query()->whereKey($linea->getAttribute('venta_id'))->firstOrFail();
        $anulaciones->update(['genera_merma' => true]);
        $this->merma->guardar($operacion, $venta, $linea, [
            'anulacion_id' => $anulacion->id, 'cantidad_mil' => $anulacion->cantidad_mil, 'causa' => $anulacion->causa,
            'causa_texto' => $anulacion->causa_texto, 'ocurrido_en' => $datos['ocurrido_en'],
        ], $datos['merma_id']);

        return ['merma_id' => $datos['merma_id']];
    }
}
