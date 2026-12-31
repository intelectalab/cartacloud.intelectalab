<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class TramoTrabajado
{
    public int $segundos;

    public function __construct(
        public Marcacion $entrada,
        public Marcacion $salida,
    ) {
        $this->segundos = $salida->ocurridoEn->getTimestamp() - $entrada->ocurridoEn->getTimestamp();
    }
}
