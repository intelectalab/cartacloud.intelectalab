<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LibroDeCostos;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Domain\Costeo\RecetaCosteada;
use Pos\Domain\Costeo\RecetaVigente;

final readonly class ConsumoDePorcion
{
    /** @param  list<array<int, int>>  $efectos */
    public static function calcular(?RecetaVigente $receta, array $efectos, LibroDeCostos $libro): ?RecetaCosteada
    {
        $propia = $receta === null ? null : $libro->costear($receta)->receta;
        if (array_filter($efectos) === []) {
            return $propia;
        }
        $cantidades = [];
        foreach ($propia->lineas ?? [] as $linea) {
            $cantidades[$linea->insumoId] = EnteroExacto::sumar($cantidades[$linea->insumoId] ?? 0, $linea->cantidadBrutaMil);
        }
        foreach ($efectos as $efecto) {
            foreach ($efecto as $insumoId => $delta) {
                $cantidades[$insumoId] = EnteroExacto::sumar($cantidades[$insumoId] ?? 0, $delta);
            }
        }
        $usadas = array_filter($cantidades, fn (int $cantidad): bool => $cantidad > 0);

        return $usadas === [] ? null : $libro->costear(new RecetaVigente($receta->versionId ?? 0, array_map(
            fn (int $insumoId, int $cantidad): Ingrediente => new Ingrediente($insumoId, $cantidad, LineaDeReceta::RENDIMIENTO_COMPLETO_BP),
            array_keys($usadas), $usadas,
        )))->receta;
    }
}
