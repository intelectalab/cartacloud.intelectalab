<?php

namespace Pos\Infrastructure\IA;

use Pos\Domain\IA\Uso;

final readonly class RespuestaDelProveedor
{
    public function __construct(
        #[\SensitiveParameter] public ?string $texto,
        public Uso $uso,
        public ?MotivoDeFallo $motivo = null,
    ) {}
}
