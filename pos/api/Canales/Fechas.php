<?php

namespace Pos\Api\Canales;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\Request;

final class Fechas
{
    public static function revisar(Request $peticion): void
    {
        $peticion->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d']]);
        if ($peticion->filled(['desde', 'hasta']) && $peticion->string('desde')->value() > $peticion->string('hasta')->value()) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['hasta' => 'Elige una fecha final igual o posterior a la inicial.']);
        }
    }
}
