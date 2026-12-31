<?php

namespace Pos\Application\IA;

use Pos\Domain\IA\Anonimizador;
use Pos\Domain\IA\Consulta;
use Pos\Domain\IA\EsquemaEstricto;
use Pos\Domain\IA\PeticionAnonima;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\FalloDelProveedor;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Pos\Infrastructure\IA\Proveedor;

final readonly class ProbarConexion
{
    public function __construct(private Proveedor $proveedor) {}

    public function proveedor(): string
    {
        return $this->proveedor->nombre();
    }

    public function motivoDeFalla(Clave $clave, ModeloDeIa $modelo): ?MotivoDeFallo
    {
        $consulta = new Consulta('probar_conexion', 'Responde que estás listo.', '¿Listo?', new EsquemaEstricto([
            'type' => 'object', 'properties' => ['listo' => ['type' => 'boolean']], 'required' => ['listo'], 'additionalProperties' => false,
        ]), [], 200);

        try {
            $this->proveedor->responder(PeticionAnonima::desde($consulta, new Anonimizador), $clave, $modelo, config()->integer('ia.segundos_por_intento'));

            return null;
        } catch (FalloDelProveedor $falla) {
            return $falla->motivo;
        }
    }
}
