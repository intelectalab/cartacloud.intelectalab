<?php

namespace Pos\Application\Autorizaciones;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\RateLimiter;

final readonly class IntentosDePin
{
    private string $clave;

    public function __construct(string $usuario, int $enSesionDe)
    {
        $this->clave = hash('sha256', implode(':', ['pin', Tenancy::actual(), $enSesionDe, $usuario]));
    }

    public function contar(): void
    {
        if (RateLimiter::tooManyAttempts($this->clave, config()->integer('acceso.intentos_de_pin'))) {
            throw Problema::de(CodigoDeError::DemasiadosIntentos)
                ->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($this->clave)]);
        }
        RateLimiter::hit($this->clave, config()->integer('acceso.minutos_de_bloqueo') * 60);
    }

    public function olvidar(): void
    {
        RateLimiter::clear($this->clave);
    }
}
