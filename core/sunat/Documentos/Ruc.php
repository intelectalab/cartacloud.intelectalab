<?php

namespace Core\Sunat\Documentos;

final class Ruc
{
    private const array PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function esValido(string $numero): bool
    {
        if (preg_match('/\A(10|15|16|17|20)\d{9}\z/', $numero) !== 1) {
            return false;
        }
        $suma = 0;
        foreach (self::PESOS as $posicion => $peso) {
            $suma += $peso * (int) $numero[$posicion];
        }

        return (11 - $suma % 11) % 10 === (int) $numero[10];
    }
}
