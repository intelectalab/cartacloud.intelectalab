<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class CosteoDeReceta
{
    private const int MILESIMAS_POR_UNIDAD = 1000;

    /** @param  list<LineaDeReceta>  $lineas */
    public static function dePlato(array $lineas): RecetaCosteada
    {
        CosteoInvalido::si($lineas === [], MotivoDeCosteoInvalido::SinLineas);
        $costeadas = array_map(self::linea(...), $lineas);
        $costo = EnteroExacto::sumar(...array_map(fn (LineaCosteada $linea) => $linea->costoMc, $costeadas));

        return new RecetaCosteada($costeadas, $costo, Costo::enCentimos($costo));
    }

    /** @param  list<LineaDeReceta>  $lineas */
    public static function dePreparacion(array $lineas, int $producidoMil): PreparacionCosteada
    {
        CosteoInvalido::si(
            array_any($lineas, fn (LineaDeReceta $linea) => $linea->esPreparacion),
            MotivoDeCosteoInvalido::PreparacionDentroDePreparacion,
        );
        CosteoInvalido::si($producidoMil <= 0, MotivoDeCosteoInvalido::RendimientoInvalido);
        $receta = self::dePlato($lineas);

        return new PreparacionCosteada($receta, Costo::dividir(
            EnteroExacto::multiplicar($receta->costoMc, self::MILESIMAS_POR_UNIDAD),
            $producidoMil,
        ));
    }

    private static function linea(LineaDeReceta $linea): LineaCosteada
    {
        $bruta = Costo::dividir(
            EnteroExacto::multiplicar($linea->cantidadNetaMil, LineaDeReceta::RENDIMIENTO_COMPLETO_BP),
            $linea->rendimientoBp,
        );

        return new LineaCosteada($linea->insumoId, $bruta, Costo::deCantidad($bruta, $linea->costoUnitMc));
    }
}
