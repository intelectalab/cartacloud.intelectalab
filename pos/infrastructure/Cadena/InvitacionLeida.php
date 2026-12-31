<?php

namespace Pos\Infrastructure\Cadena;

final readonly class InvitacionLeida
{
    public function __construct(
        public int $matrizId,
        public string $marca,
        public int $regaliaBp,
        public int $marketingBp,
        public string $desde,
        public string $venceEn,
    ) {}
}
