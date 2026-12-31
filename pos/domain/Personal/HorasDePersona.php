<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class HorasDePersona
{
    public int $segundos;

    /**
     * @param  list<TramoTrabajado>  $tramos
     * @param  list<Marcacion>  $sinPareja
     */
    public function __construct(
        public int $personaId,
        public array $tramos,
        public array $sinPareja,
    ) {
        $this->segundos = array_sum(array_map(fn (TramoTrabajado $tramo) => $tramo->segundos, $tramos));
    }
}
