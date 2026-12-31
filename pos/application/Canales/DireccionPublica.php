<?php

namespace Pos\Application\Canales;

use Core\Auth\Tenancy\Tenancy;

final class DireccionPublica
{
    private const string LETRAS = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const int LARGO_DEL_CODIGO = 16;

    private const int BYTES_DEL_SEGUIMIENTO = 24;

    public static function codigo(): string
    {
        $codigo = '';
        for ($i = 0; $i < self::LARGO_DEL_CODIGO; $i++) {
            $codigo .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }

        return Tenancy::actual()."-$codigo";
    }

    public static function seguimiento(): string
    {
        return Tenancy::actual().'-'.bin2hex(random_bytes(self::BYTES_DEL_SEGUIMIENTO));
    }

    public static function empresaDe(string $direccion): ?int
    {
        return preg_match('/\A([1-9]\d{0,17})-[0-9a-z]{16,48}\z/', $direccion, $partes) === 1 ? (int) $partes[1] : null;
    }
}
