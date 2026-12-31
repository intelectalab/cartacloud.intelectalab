<?php

namespace Pos\Application\IA;

use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;

final readonly class CambiarModelo
{
    public function __construct(private ProbarConexion $conexion) {}

    public function cambiar(ModeloDeIa $modelo): ?MotivoDeFallo
    {
        $modelo->proveedor = $this->conexion->proveedor();
        $clave = ClaveGuardada::vigente($modelo->proveedor);
        $motivo = $clave === null ? null : $this->conexion->motivoDeFalla($clave, $modelo);
        if ($motivo === null) {
            $modelo->save();
        }

        return $motivo;
    }
}
