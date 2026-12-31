<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

final readonly class AjustesDeSeguridad
{
    public function __construct(public ?bool $pidePin = null, public ?bool $autorizaLoPropio = null) {}

    /** @return array{pide_pin: bool|null, autoriza_lo_propio: bool|null} */
    public function comoDatos(): array
    {
        return ['pide_pin' => $this->pidePin, 'autoriza_lo_propio' => $this->autorizaLoPropio];
    }
}
