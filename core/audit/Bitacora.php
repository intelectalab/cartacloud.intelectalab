<?php

namespace Core\Audit;

use BackedEnum;
use Core\Auth\PersonaActual;

final class Bitacora
{
    /** @param  array<string, mixed>  $detalle */
    public static function registrar(
        BackedEnum $accion,
        string $objetoTipo,
        int|string $objetoId,
        array $detalle = [],
        ?int $localId = null,
    ): void {
        $peticion = request();

        RegistroDeBitacora::query()->create([
            'accion' => $accion->value,
            'objeto_tipo' => $objetoTipo,
            'objeto_id' => (string) $objetoId,
            'detalle' => $detalle === [] ? null : $detalle,
            'local_id' => $localId,
            'usuario_id' => PersonaActual::id(),
            'dispositivo_id' => $peticion->attributes->get('dispositivo_id'),
            'ip' => $peticion->route() === null ? null : $peticion->ip(),
        ]);
    }
}
