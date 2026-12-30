<?php

namespace Core\Auth\Tenancy;

final class CacheDeTenant
{
    public static function clave(string $clave): string
    {
        return 't'.Tenancy::actual().":$clave";
    }
}
