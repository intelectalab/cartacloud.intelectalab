<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Illuminate\Validation\Rule;

final readonly class GuardarAnotacion implements Manejador
{
    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'accion' => ['required', Rule::in(AccionDeSincronizacion::delEquipo())],
            'objeto_tipo' => ['nullable', 'string', 'max:60'],
            'objeto_id' => ['nullable', 'string', 'max:60', 'required_with:objeto_tipo'],
            'detalle' => ['nullable', 'array', 'max:20'],
            'detalle.pin' => ['prohibited'],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);
        $sobreElEquipo = ! isset($datos['objeto_tipo']);
        Bitacora::registrar(
            AccionDeSincronizacion::from($datos['accion']),
            $sobreElEquipo ? 'dispositivo' : $datos['objeto_tipo'],
            $sobreElEquipo ? $operacion->dispositivo->id : $datos['objeto_id'],
            [...($datos['detalle'] ?? []), 'ocurrido_en' => $datos['ocurrido_en']],
            $operacion->dispositivo->local_id,
        );

        return [];
    }
}
