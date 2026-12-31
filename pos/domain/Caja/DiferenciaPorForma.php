<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class DiferenciaPorForma
{
    public int $diferenciaCent;

    public function __construct(
        public FormaDePago $forma,
        public int $esperadoCent,
        public int $declaradoCent,
    ) {
        $this->diferenciaCent = $declaradoCent - $esperadoCent;
    }
}
