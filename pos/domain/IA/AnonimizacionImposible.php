<?php

namespace Pos\Domain\IA;

use RuntimeException;

final class AnonimizacionImposible extends RuntimeException
{
    public static function textoIlegible(): self
    {
        return new self('El texto no se pudo revisar, así que no se envía.');
    }

    public static function referenciaDesconocida(): self
    {
        return new self('La respuesta menciona un dato que nunca se envió.');
    }

    public static function noSeGuarda(): self
    {
        return new self('La correspondencia de datos personales vive solo en memoria.');
    }
}
