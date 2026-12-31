<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

final class CupoDeMesas
{
    /**
     * @param  list<int>  $capacidades
     * @param  list<int>  $grupos
     */
    public static function alcanza(array $capacidades, array $grupos): bool
    {
        sort($capacidades);
        rsort($grupos);
        foreach ($grupos as $personas) {
            $capacidades = self::sentar($capacidades, $personas);
            if ($capacidades === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<int>  $libres
     * @return list<int>|null
     */
    private static function sentar(array $libres, int $personas): ?array
    {
        foreach ($libres as $posicion => $capacidad) {
            if ($capacidad >= $personas) {
                array_splice($libres, $posicion, 1);

                return $libres;
            }
        }
        while ($personas > 0 && $libres !== []) {
            $personas -= array_pop($libres);
        }

        return $personas > 0 ? null : $libres;
    }
}
