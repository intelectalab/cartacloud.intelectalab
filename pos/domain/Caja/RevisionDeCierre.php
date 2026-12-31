<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class RevisionDeCierre
{
    /** @param  list<ImpedimentoDeCierre>  $impedimentos */
    public function __construct(
        public EstadoDelTurno $estado,
        public array $impedimentos,
        public ?Arqueo $arqueo,
    ) {}
}
