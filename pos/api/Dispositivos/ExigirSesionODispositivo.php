<?php

namespace Pos\Api\Dispositivos;

use Closure;
use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Pos\Application\Dispositivos\TokenDeDispositivo;
use Symfony\Component\HttpFoundation\Response;

final readonly class ExigirSesionODispositivo implements AuthenticatesRequests
{
    public function __construct(private ExigirSesion $sesion, private ExigirDispositivo $dispositivo) {}

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        return TokenDeDispositivo::parece((string) $peticion->bearerToken())
            ? $this->dispositivo->handle($peticion, $siguiente, 'con_persona')
            : $this->sesion->handle($peticion, $siguiente);
    }
}
