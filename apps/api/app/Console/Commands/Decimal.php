<?php

namespace App\Console\Commands;

final class Decimal
{
    public static function aEntero(string $escrito, int $decimales): ?int
    {
        if (preg_match('/^(\d{1,6})(?:\.(\d{1,'.$decimales.'}))?$/', $escrito, $partes) !== 1) {
            return null;
        }

        return (int) ($partes[1].str_pad($partes[2] ?? '', $decimales, '0'));
    }
}
