<?php

namespace Pos\Application\Dispositivos;

use Pos\Infrastructure\Dispositivos\Dispositivo;

final readonly class EquipoRegistrado
{
    public function __construct(public Dispositivo $dispositivo, public string $token) {}
}
