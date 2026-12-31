<?php

namespace Tests\Violaciones\Cruces;

use Core\Auth\Tenancy\Tenancy;
use Pos\Infrastructure\Permisos\Local;

final class MiraOtraEmpresa
{
    public static function locales(int $empresaId): int
    {
        return Tenancy::ejecutarComo($empresaId, fn (): int => Local::query()->count());
    }
}
