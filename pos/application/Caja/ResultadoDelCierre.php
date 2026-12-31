<?php

namespace Pos\Application\Caja;

use Pos\Domain\Caja\Arqueo;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Caja\ImpedimentoDeCierre;

final readonly class ResultadoDelCierre
{
    /** @param  list<ImpedimentoDeCierre>  $impedimentos */
    public function __construct(
        public EstadoDelTurno $estado,
        public array $impedimentos,
        public int $declaracion,
        public Arqueo $arqueo,
    ) {}
}
