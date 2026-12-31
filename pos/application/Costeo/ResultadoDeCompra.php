<?php

namespace Pos\Application\Costeo;

final readonly class ResultadoDeCompra
{
    /** @param  list<AlertaDeInsumo>  $alertas */
    public function __construct(
        public int $recepcionId,
        public array $alertas,
    ) {}
}
