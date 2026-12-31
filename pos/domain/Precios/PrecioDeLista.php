<?php

declare(strict_types=1);

namespace Pos\Domain\Precios;

final readonly class PrecioDeLista
{
    public function __construct(
        public int $listaId,
        public ?int $localId,
        public ?string $canal,
        public int $precioCent,
    ) {}

    public function sirvePara(int $localId, string $canal): bool
    {
        return ($this->localId ?? $localId) === $localId && ($this->canal ?? $canal) === $canal;
    }

    public function detalle(): int
    {
        return ($this->localId === null ? 0 : 2) + ($this->canal === null ? 0 : 1);
    }
}
