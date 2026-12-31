<?php

namespace Core\Auth\Interno;

use Closure;
use Core\Auth\Acceso\Cuenta;
use Core\Auth\Acceso\ErrorDeAcceso;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExigirOperador implements AuthenticatesRequests
{
    public const string AUN_SIN_SEGUNDO_FACTOR = self::class.':aun_sin_segundo_factor';

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $modo = ''): Response
    {
        $operador = AccesoInterno::operadorConSesion((string) $peticion->bearerToken()) ?? throw new AuthenticationException;
        if ($modo !== 'aun_sin_segundo_factor' && config()->boolean('acceso.segundo_factor_interno_obligatorio')
            && Cuenta::query()->whereKey($operador->cuenta_id)->value('segundo_factor_activo_en') === null) {
            throw ErrorDeAcceso::FaltaActivarSegundoFactor->problema();
        }
        EquipoInterno::fijar($operador->id);

        return $siguiente($peticion);
    }
}
