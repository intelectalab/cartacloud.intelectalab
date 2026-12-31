<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

final readonly class RepartoDeCombo
{
    private const int MILESIMAS_POR_UNIDAD = 1000;

    /**
     * @param  list<array{producto_id: int, cantidad_mil: int, area_preparacion_id: int|null}>  $componentes
     * @return list<array{producto_id: int, cantidad_mil: int, area_preparacion_id: int|null}>
     */
    public static function enAreas(int $cantidadMil, ?int $areaDelComboId, array $componentes): array
    {
        return array_map(fn (array $componente): array => [
            'producto_id' => $componente['producto_id'],
            'cantidad_mil' => self::cantidad($componente['cantidad_mil'], $cantidadMil),
            'area_preparacion_id' => $componente['area_preparacion_id'] ?? $areaDelComboId,
        ], $componentes);
    }

    public static function cantidad(int $porComboMil, int $combosMil): int
    {
        return Redondeo::dividir(EnteroExacto::multiplicar($porComboMil, $combosMil), self::MILESIMAS_POR_UNIDAD);
    }
}
