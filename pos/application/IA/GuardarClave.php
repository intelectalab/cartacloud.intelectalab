<?php

namespace Pos\Application\IA;

use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;

final readonly class GuardarClave
{
    public function __construct(private ProbarConexion $conexion) {}

    public function guardar(Clave $clave): ?MotivoDeFallo
    {
        $motivo = $this->conexion->motivoDeFalla($clave, ModeloDeIa::vigente($this->conexion->proveedor()));
        if ($motivo === null) {
            ClaveGuardada::reemplazar($this->conexion->proveedor(), $clave);
        }

        return $motivo;
    }
}
