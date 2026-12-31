<?php

namespace Pos\Application\Sincronizacion;

use Illuminate\Validation\Rule;
use Pos\Domain\Sincronizacion\EstadoDeComanda;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Sincronizacion\ComandasRecibidas;

final readonly class GuardarComanda implements Manejador
{
    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'comanda_id' => ['required', 'uuid'],
            'venta_id' => ['required', 'uuid'],
            'area_preparacion_id' => ['required', 'integer:strict', 'min:1'],
            'tanda' => ['required', 'integer:strict', 'min:1'],
            'es_anadido' => ['nullable', 'boolean'],
            'es_anulacion' => ['nullable', 'boolean'],
            'mesa_texto' => ['nullable', 'string', 'max:80'],
            'mozo_id' => ['nullable', 'integer:strict', 'min:1'],
            'enviada_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'estado' => ['required', Rule::enum(EstadoDeComanda::class)],
            'listo_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'entregado_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'items' => ['required', 'list', 'min:1', 'max:300'],
            'items.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'items.*.linea_id' => ['required', 'uuid'],
            'items.*.cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'items.*.texto' => ['required', 'string', 'max:200'],
            'items.*.modificadores' => ['nullable', 'list', 'max:50'],
            'items.*.modificadores.*' => ['string', 'max:200'],
        ]);
        $localId = $operacion->dispositivo->local_id;
        if (Area::query()->whereKey($datos['area_preparacion_id'])->where('local_id', $localId)->doesntExist()) {
            throw OperacionRechazada::porDatos(['area_preparacion_id' => 'El área no es de este local.']);
        }
        if (! ComandasRecibidas::guardar($localId, $datos)) {
            throw new OperacionRechazada(MotivoDeRechazo::YaRegistrado);
        }

        return ['comanda_id' => $datos['comanda_id']];
    }
}
