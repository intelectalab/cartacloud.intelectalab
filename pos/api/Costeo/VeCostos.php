<?php

namespace Pos\Api\Costeo;

use Core\Auth\PersonaActual;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class VeCostos
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function en(int $localId): bool
    {
        return $this->asignaciones->permisosDe(PersonaActual::exigir())->tiene(Capacidad::RecetaVerCosto, $localId);
    }
}
