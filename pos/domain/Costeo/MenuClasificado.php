<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class MenuClasificado
{
    /** @param  list<PlatoClasificado>  $platos */
    public function __construct(
        public array $platos,
        public ?int $contribucionMediaCent,
        public ?int $popularidadMinimaMil,
    ) {}

    /** @return list<PlatoClasificado> */
    public function porContribucionUnitaria(): array
    {
        return $this->ordenar(fn (PlatoClasificado $a, PlatoClasificado $b) => Fraccion::comparar(
            $b->contribucionTotalCent,
            $b->unidadesMil,
            $a->contribucionTotalCent,
            $a->unidadesMil,
        ));
    }

    /** @return list<PlatoClasificado> */
    public function porContribucionTotal(): array
    {
        return $this->ordenar(
            fn (PlatoClasificado $a, PlatoClasificado $b) => $b->contribucionTotalCent <=> $a->contribucionTotalCent,
        );
    }

    /**
     * @param  callable(PlatoClasificado, PlatoClasificado): int  $orden
     * @return list<PlatoClasificado>
     */
    private function ordenar(callable $orden): array
    {
        $vendidos = array_filter($this->platos, fn (PlatoClasificado $plato) => $plato->unidadesMil > 0);
        $sinVenta = array_filter($this->platos, fn (PlatoClasificado $plato) => $plato->unidadesMil === 0);
        usort($vendidos, $orden);

        return [...$vendidos, ...array_values($sinVenta)];
    }
}
