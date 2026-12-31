<?php

namespace Pos\Infrastructure\IA;

use Pos\Domain\IA\PeticionAnonima;

interface Proveedor
{
    public function nombre(): string;

    public function responder(PeticionAnonima $peticion, Clave $clave, ModeloDeIa $modelo, int $segundos): RespuestaDelProveedor;
}
