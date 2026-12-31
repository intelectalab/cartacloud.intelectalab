<?php

namespace Core\Auth\Acceso;

use Closure;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Core\Billing\Suscripcion;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ExigirSesion implements AuthenticatesRequests
{
    public function __construct(private Sesiones $sesiones) {}

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        $membresia = $this->sesiones->membresiaDe((string) $peticion->bearerToken()) ?? throw new AuthenticationException;
        Tenancy::fijar($membresia->tenant_id);
        PersonaActual::fijar($membresia->usuario_id);
        Suscripcion::revisar($peticion);

        return $siguiente($peticion);
    }
}
