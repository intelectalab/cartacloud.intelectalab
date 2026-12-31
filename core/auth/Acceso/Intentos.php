<?php

namespace Core\Auth\Acceso;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Support\Facades\RateLimiter;

final readonly class Intentos
{
    /** @var array<string, int> */
    private array $limites;

    public function __construct(private string $correo, string $equipo)
    {
        $correo = hash('sha256', $this->correo);
        $this->limites = [
            "acceso:ambos:$correo:$equipo" => config()->integer('acceso.intentos_por_correo_y_equipo'),
            "acceso:correo:$correo" => config()->integer('acceso.intentos_por_correo'),
            "acceso:equipo:$equipo" => config()->integer('acceso.intentos_por_equipo'),
        ];
    }

    public function contar(): void
    {
        foreach ($this->limites as $clave => $maximo) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                throw Problema::de(CodigoDeError::DemasiadosIntentos)
                    ->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($clave)]);
            }
        }
        foreach (array_keys($this->limites) as $clave) {
            RateLimiter::hit($clave, config()->integer('acceso.minutos_de_bloqueo') * 60);
        }
    }

    public function olvidar(): void
    {
        foreach (array_keys($this->limites) as $clave) {
            str_starts_with($clave, 'acceso:ambos:') ? RateLimiter::clear($clave) : RateLimiter::decrement($clave);
        }
    }
}
