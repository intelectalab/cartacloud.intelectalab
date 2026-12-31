<?php

namespace Pos\Application\Comprobantes;

final readonly class NuevaNota
{
    /** @param  array<int, int>  $cantidades */
    public function __construct(public string $motivoCodigo, public string $motivo, public array $cantidades = []) {}
}
