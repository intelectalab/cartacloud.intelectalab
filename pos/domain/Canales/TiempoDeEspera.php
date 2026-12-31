<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

final class TiempoDeEspera
{
    private const array TRAMOS = [2, 4, 6, PHP_INT_MAX];

    public static function tramo(int $personas): int
    {
        foreach (self::TRAMOS as $tramo => $maximo) {
            if ($personas <= $maximo) {
                return $tramo;
            }
        }

        return array_key_last(self::TRAMOS);
    }

    /** @param  array<int, int>  $mesasPorTramo */
    public static function tramoDeMesa(int $personas, array $mesasPorTramo): ?int
    {
        for ($tramo = self::tramo($personas); $tramo < count(self::TRAMOS); $tramo++) {
            if (($mesasPorTramo[$tramo] ?? 0) > 0) {
                return $tramo;
            }
        }

        return null;
    }

    /**
     * @param  array<int, int>  $mesasPorTramo
     * @param  array<int, int>  $rotacionPorTramo
     * @param  list<int>  $gruposDelante
     */
    public static function estimar(int $personas, array $gruposDelante, array $mesasPorTramo, array $rotacionPorTramo): ?int
    {
        $tramo = self::tramoDeMesa($personas, $mesasPorTramo);
        $rotacion = $rotacionPorTramo[self::tramo($personas)] ?? null;
        if ($tramo === null || $rotacion === null) {
            return null;
        }
        $delante = count(array_filter($gruposDelante, fn (int $otros): bool => self::tramoDeMesa($otros, $mesasPorTramo) === $tramo));
        $mesas = $mesasPorTramo[$tramo];

        return intdiv($rotacion * ($delante + 1) + $mesas - 1, $mesas);
    }
}
