<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

final readonly class RedaccionFiel
{
    private const int LARGO_MAXIMO = 900;

    public static function acepta(string $texto, string $original): bool
    {
        $texto = trim($texto);

        return $texto !== '' && mb_strlen($texto) <= self::LARGO_MAXIMO
            && preg_match('/[\p{So}\p{Sk}\x{1F000}-\x{1FAFF}\x{FE0F}<>{}\[\]]/u', $texto) === 0
            && array_diff(self::cifras($texto), self::cifras($original)) === []
            && array_diff(self::cifras($original), self::cifras($texto)) === [];
    }

    /** @return list<string> */
    private static function cifras(string $texto): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', $texto, $halladas);

        return array_values(array_unique($halladas[0]));
    }
}
