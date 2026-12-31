<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class LineaDeReparto
{
    public function __construct(
        public int $personaId,
        public int $horasMil,
        public int $factorBp,
        public int $montoCent,
    ) {}
}
