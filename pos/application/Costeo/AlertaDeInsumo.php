<?php

namespace Pos\Application\Costeo;

final readonly class AlertaDeInsumo
{
    public function __construct(
        public int $insumoId,
        public int $variacionBp,
        public int $costoAnteriorMc,
        public int $costoNuevoMc,
    ) {}
}
