<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class Recargo
{
    public function __construct(
        public BaseDeRecargo $base,
        public int $bp,
    ) {}
}
