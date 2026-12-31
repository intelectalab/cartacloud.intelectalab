<?php

namespace Core\Auth\Interno;

use Core\Auth\Acceso\Cuenta;

final class CorreosDelEquipo
{
    /** @return array<int, string> */
    public static function activos(): array
    {
        $cuentas = Operador::query()->whereNull('suspendido_en')->pluck('cuenta_id', 'id');
        $correos = Cuenta::query()->whereIn('id', $cuentas->values())->whereNotNull('contrasena_hash')->pluck('correo', 'id');

        return $cuentas->map(fn (int $cuenta): string => $correos->get($cuenta, ''))->filter(fn (string $correo): bool => $correo !== '')->all();
    }
}
