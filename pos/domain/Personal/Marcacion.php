<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use DateTimeImmutable;

final readonly class Marcacion
{
    public function __construct(
        public int $personaId,
        public TipoDeMarcacion $tipo,
        public DateTimeImmutable $ocurridoEn,
    ) {}
}
