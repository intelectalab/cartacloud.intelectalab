<?php

namespace Pos\Application\Costeo;

use Pos\Domain\Costeo\DiferenciaDeConteo;

final readonly class LineaDelConteo
{
    public function __construct(
        public int $insumoId,
        public int $contadoMil,
        public ?DiferenciaDeConteo $diferencia,
        public ?string $causa,
    ) {}
}
