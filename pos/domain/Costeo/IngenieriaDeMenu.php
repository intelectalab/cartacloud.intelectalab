<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class IngenieriaDeMenu
{
    public const int POPULARIDAD_POR_DEFECTO_BP = 7000;

    private const int PLATOS_PARA_COMPARAR = 2;

    private const int MILESIMAS_POR_UNIDAD = 1000;

    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    /**
     * @param  list<PlatoVendido>  $platos
     * @return array<int, MenuClasificado>
     */
    public static function porCategoria(array $platos, int $popularidadBp = self::POPULARIDAD_POR_DEFECTO_BP): array
    {
        $categorias = [];
        foreach ($platos as $plato) {
            $categorias[$plato->categoriaId][] = $plato;
        }

        return array_map(fn (array $grupo) => self::clasificar($grupo, $popularidadBp), $categorias);
    }

    /** @param  list<PlatoVendido>  $platos */
    public static function clasificar(array $platos, int $popularidadBp = self::POPULARIDAD_POR_DEFECTO_BP): MenuClasificado
    {
        CosteoInvalido::si($popularidadBp <= 0, MotivoDeCosteoInvalido::UmbralInvalido);
        $unidades = EnteroExacto::sumar(...array_map(fn (PlatoVendido $plato) => $plato->unidadesMil, $platos));
        $contribucion = EnteroExacto::sumar(...array_map(fn (PlatoVendido $plato) => $plato->contribucionCent, $platos));
        $vendidos = array_filter($platos, fn (PlatoVendido $plato) => $plato->unidadesMil > 0);
        $seComparan = count($vendidos) >= self::PLATOS_PARA_COMPARAR;

        return new MenuClasificado(
            array_map(fn (PlatoVendido $plato) => new PlatoClasificado(
                $plato->productoId,
                $plato->unidadesMil,
                $plato->contribucionCent,
                self::porUnidad($plato->contribucionCent, $plato->unidadesMil),
                $seComparan && $plato->unidadesMil > 0
                    ? self::cuadrante($plato, $unidades, $contribucion, count($platos), $popularidadBp)
                    : null,
            ), $platos),
            self::porUnidad($contribucion, $unidades),
            $unidades === 0 ? null : Costo::dividir(
                EnteroExacto::multiplicar($unidades, $popularidadBp),
                EnteroExacto::multiplicar(count($platos), self::PUNTOS_BASICOS_POR_ENTERO),
            ),
        );
    }

    private static function porUnidad(int $contribucionCent, int $unidadesMil): ?int
    {
        return $unidadesMil === 0 ? null : Costo::dividir(
            EnteroExacto::multiplicar($contribucionCent, self::MILESIMAS_POR_UNIDAD),
            $unidadesMil,
        );
    }

    private static function cuadrante(
        PlatoVendido $plato,
        int $unidades,
        int $contribucion,
        int $platos,
        int $popularidadBp,
    ): Cuadrante {
        $popularidad = Fraccion::comparar(
            EnteroExacto::multiplicar($plato->unidadesMil, $platos),
            $unidades,
            $popularidadBp,
            self::PUNTOS_BASICOS_POR_ENTERO,
        );
        $aporte = Fraccion::comparar($plato->contribucionCent, $plato->unidadesMil, $contribucion, $unidades);

        return Cuadrante::segun($popularidad >= 0, $aporte >= 0);
    }
}
