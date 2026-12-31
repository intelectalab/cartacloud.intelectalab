<?php

namespace Pos\Application\Costeo;

use Pos\Domain\Costeo\FormaDePagoAProveedor;

final readonly class PagoNuevo
{
    public function __construct(
        public FormaDePagoAProveedor $forma,
        public ?string $turnoId = null,
        public ?string $referencia = null,
    ) {}
}
