<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Closure;

final readonly class LibroDeCostos
{
    /**
     * @param  array<int, int>  $promedios
     * @param  array<int, RecetaVigente>  $preparaciones
     */
    public function __construct(
        private array $promedios,
        private array $preparaciones,
    ) {}

    public function con(int $insumoId, int $costoUnitMc): self
    {
        $promedios = array_filter(
            $this->promedios,
            fn (int $id) => ! ($this->preparaciones[$id] ?? null)?->usa($insumoId),
            ARRAY_FILTER_USE_KEY,
        );

        return new self([$insumoId => $costoUnitMc] + $promedios, $this->preparaciones);
    }

    public function usa(RecetaVigente $receta, int $insumoId): bool
    {
        return $receta->usa($insumoId) || array_any(
            $receta->ingredientes,
            fn (Ingrediente $ingrediente) => ($this->preparaciones[$ingrediente->insumoId] ?? null)?->usa($insumoId) === true,
        );
    }

    public function costear(RecetaVigente $receta): PlatoCosteado
    {
        [$lineas, $sinCosto] = $this->valorizar($receta, $this->costoUnitario(...));

        return new PlatoCosteado(CosteoDeReceta::dePlato($lineas), $sinCosto);
    }

    /** @return array{int, list<int>} */
    private function costoUnitario(int $insumoId): array
    {
        $receta = $this->preparaciones[$insumoId] ?? null;
        if ($receta === null || ($this->promedios[$insumoId] ?? 0) > 0) {
            return $this->costoPromedio($insumoId);
        }

        [$lineas, $sinCosto] = $this->valorizar($receta, $this->costoPromedio(...));

        return [CosteoDeReceta::dePreparacion($lineas, $receta->rendimientoMil)->costoUnitMc, $sinCosto];
    }

    /** @return array{int, list<int>} */
    private function costoPromedio(int $insumoId): array
    {
        $promedio = $this->promedios[$insumoId] ?? 0;

        return [$promedio, $promedio === 0 ? [$insumoId] : []];
    }

    /**
     * @param  Closure(int): array{int, list<int>}  $costoDe
     * @return array{list<LineaDeReceta>, list<int>}
     */
    private function valorizar(RecetaVigente $receta, Closure $costoDe): array
    {
        $lineas = [];
        $sinCosto = [];
        foreach ($receta->ingredientes as $ingrediente) {
            [$costo, $faltan] = $costoDe($ingrediente->insumoId);
            $sinCosto = [...$sinCosto, ...$faltan];
            $lineas[] = new LineaDeReceta(
                $ingrediente->insumoId,
                isset($this->preparaciones[$ingrediente->insumoId]),
                $ingrediente->cantidadNetaMil,
                $ingrediente->rendimientoBp,
                $costo,
            );
        }

        return [$lineas, array_values(array_unique($sinCosto))];
    }
}
