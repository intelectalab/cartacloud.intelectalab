<?php

namespace Pos\Application\Comercial;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Comercial\RepartoDeCombo;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\RecetaCosteada;
use Pos\Domain\Costeo\RecetaVigente;

final readonly class ConsumosDeLaVenta
{
    /** @param  array<string, list<array{componente: string|null, version: int|null, unidades: int, receta: RecetaCosteada|null}>>  $porciones */
    public function __construct(private array $porciones) {}

    public function costoUnitMc(string $lineaId): int
    {
        return EnteroExacto::sumar(...array_map(
            fn (array $porcion): int => Costo::deCantidad($porcion['unidades'], $porcion['receta']->costoMc ?? 0), $this->porciones[$lineaId] ?? [],
        ));
    }

    public function versionDe(string $lineaId, ?string $componenteId = null): ?int
    {
        return $this->porcion($lineaId, $componenteId)['version'] ?? null;
    }

    public function costoDelComponenteMc(string $lineaId, string $componenteId): int
    {
        return $this->porcion($lineaId, $componenteId)['receta']->costoMc ?? 0;
    }

    /**
     * @param  array<string, int>  $cantidades
     * @return array<int, int>
     */
    public function insumos(array $cantidades): array
    {
        $insumos = [];
        foreach ($cantidades as $lineaId => $cantidadMil) {
            foreach ($this->porciones[$lineaId] ?? [] as $porcion) {
                $unidades = RepartoDeCombo::cantidad($porcion['unidades'], $cantidadMil);
                foreach ($porcion['receta']->lineas ?? [] as $linea) {
                    $usada = Costo::dividir(EnteroExacto::multiplicar($linea->cantidadBrutaMil, $unidades), RecetaVigente::UNA_PORCION_MIL);
                    $insumos[$linea->insumoId] = EnteroExacto::sumar($insumos[$linea->insumoId] ?? 0, $usada);
                }
            }
        }

        return $insumos;
    }

    /** @return array{componente: string|null, version: int|null, unidades: int, receta: RecetaCosteada|null}|null */
    private function porcion(string $lineaId, ?string $componenteId): ?array
    {
        return array_find($this->porciones[$lineaId] ?? [], fn (array $porcion): bool => $porcion['componente'] === $componenteId);
    }
}
