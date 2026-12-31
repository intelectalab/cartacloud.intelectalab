<?php

namespace Pos\Domain\IA;

final readonly class Uso
{
    public function __construct(public int $entrada = 0, public int $salida = 0) {}
}
