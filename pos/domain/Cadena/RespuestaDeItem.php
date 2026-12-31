<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

final readonly class RespuestaDeItem
{
    public function __construct(
        public bool $cumple,
        public bool $conFoto,
    ) {}
}
