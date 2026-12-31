<?php

namespace Pos\Domain\IA;

final readonly class DatoPersonal
{
    public function __construct(
        public TipoDeDato $tipo,
        #[\SensitiveParameter] public string $valor,
        public bool $declarada = true,
    ) {}
}
