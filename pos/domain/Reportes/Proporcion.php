<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\Costo;

final readonly class Proporcion
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    public static function enPuntosBasicos(int $parte, int $total): ?int
    {
        return $total > 0 ? Costo::dividir(EnteroExacto::multiplicar($parte, self::PUNTOS_BASICOS_POR_ENTERO), $total) : null;
    }

    public static function promedio(int $suma, int $cantidad): ?int
    {
        return $cantidad > 0 ? Costo::dividir($suma, $cantidad) : null;
    }
}
