<?php

namespace Pos\Infrastructure\Sincronizacion;

use Pos\Domain\Costeo\LibroDeCostos;
use Pos\Domain\Costeo\PlatoCosteado;
use Pos\Domain\Costeo\RecetaVigente;

final readonly class RecetasDeLaVenta
{
    /** @param  array<int, RecetaVigente>  $recetas */
    public function __construct(private array $recetas, private LibroDeCostos $libro) {}

    public function versionDe(?int $productoId): ?int
    {
        return ($this->recetas[$productoId ?? 0] ?? null)?->versionId;
    }

    public function platoDe(?int $productoId): ?PlatoCosteado
    {
        $receta = $this->recetas[$productoId ?? 0] ?? null;

        return $receta === null ? null : $this->libro->costear($receta);
    }

    public function costoUnitMc(?int $productoId): int
    {
        return $this->platoDe($productoId)->receta->costoMc ?? 0;
    }
}
