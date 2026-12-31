<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

final readonly class NumeracionDeSeries
{
    private const int CIFRAS = 3;

    private const int MAXIMO = 999;

    /**
     * @param  array<string, string>  $letras
     * @param  list<string>  $usadas
     * @return array<string, string>
     */
    public static function siguientes(array $letras, array $usadas): array
    {
        $numero = 1 + array_reduce($usadas, fn (int $mayor, string $serie): int => max($mayor, self::numeroDe($serie)), 0);
        if ($numero > self::MAXIMO) {
            throw new SeriesAgotadas;
        }

        return array_map(fn (string $letra): string => $letra.str_pad((string) $numero, self::CIFRAS, '0', STR_PAD_LEFT), $letras);
    }

    private static function numeroDe(string $serie): int
    {
        return preg_match('/\A[A-Z](\d{3})\z/', $serie, $partes) === 1 ? (int) $partes[1] : 0;
    }
}
