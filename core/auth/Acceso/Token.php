<?php

namespace Core\Auth\Acceso;

final class Token
{
    public static function nuevo(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function resumen(string $token): string
    {
        return hash('sha256', $token);
    }
}
