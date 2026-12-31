<?php

namespace Pos\Application\Sincronizacion;

use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use RuntimeException;

final class OperacionRechazada extends RuntimeException
{
    /** @param  array<string, string>  $campos */
    public function __construct(public readonly MotivoDeRechazo $motivo, public readonly array $campos = [])
    {
        parent::__construct($motivo->value);
    }

    /** @param  array<string, string>  $campos */
    public static function porDatos(array $campos): self
    {
        return new self(MotivoDeRechazo::DatosInvalidos, $campos);
    }
}
