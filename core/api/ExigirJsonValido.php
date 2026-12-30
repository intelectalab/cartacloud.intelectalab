<?php

namespace Core\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExigirJsonValido
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        $contenido = $peticion->getContent();
        if ($contenido !== '' && $peticion->isJson() && ! is_array(json_decode($contenido, true))) {
            throw Problema::de(CodigoDeError::PeticionMalFormada);
        }

        return $siguiente($peticion);
    }
}
