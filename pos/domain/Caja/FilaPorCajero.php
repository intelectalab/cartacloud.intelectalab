<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class FilaPorCajero
{
    public function __construct(
        public int $cajeroId,
        public int $turnos,
        public int $faltanteCent,
        public int $sobranteCent,
        public int $diferenciaCent,
        public int $recargoCent,
    ) {}
}
