<?php

namespace Core\Auth\Interno;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExigirOperador implements AuthenticatesRequests
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        $operador = AccesoInterno::operadorConSesion((string) $peticion->bearerToken()) ?? throw new AuthenticationException;
        EquipoInterno::fijar($operador->id);

        return $siguiente($peticion);
    }
}
