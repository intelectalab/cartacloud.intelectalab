<?php

namespace Pos\Infrastructure\Costeo;

final readonly class Origen
{
    public function __construct(
        public string $tipo,
        public int|string $id,
    ) {}
}
