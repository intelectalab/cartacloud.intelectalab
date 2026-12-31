<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class RecetaVigente
{
    public const int UNA_PORCION_MIL = 1000;

    /** @param  list<Ingrediente>  $ingredientes */
    public function __construct(
        public int $versionId,
        public array $ingredientes,
        public int $rendimientoMil = self::UNA_PORCION_MIL,
    ) {}

    public function usa(int $insumoId): bool
    {
        return array_any($this->ingredientes, fn (Ingrediente $ingrediente) => $ingrediente->insumoId === $insumoId);
    }
}
