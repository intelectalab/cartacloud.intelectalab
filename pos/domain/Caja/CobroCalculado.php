<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class CobroCalculado
{
    public function __construct(
        public int $cuentaCent,
        public int $propinaCent,
        public int $cobradoCent,
        public int $vueltoCent,
    ) {}
}
