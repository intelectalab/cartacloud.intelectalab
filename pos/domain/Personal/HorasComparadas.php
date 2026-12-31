<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class HorasComparadas
{
    public int $diferenciaSeg;

    public function __construct(
        public int $personaId,
        public int $programadosSeg,
        public int $trabajadosSeg,
    ) {
        $this->diferenciaSeg = $trabajadosSeg - $programadosSeg;
    }
}
