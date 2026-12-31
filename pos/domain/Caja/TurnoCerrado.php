<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class TurnoCerrado
{
    public function __construct(
        public int $cajeroId,
        public string $diaOperativo,
        public int $diferenciaCent,
        public int $recargoCent,
    ) {
        CajaInvalida::siEsNegativo($recargoCent);
    }
}
