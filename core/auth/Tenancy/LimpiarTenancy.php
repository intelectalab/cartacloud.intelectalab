<?php

namespace Core\Auth\Tenancy;

use Closure;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\PersonaActual;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LimpiarTenancy
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        self::olvidar();
        try {
            return $siguiente($peticion);
        } finally {
            self::olvidar();
        }
    }

    private static function olvidar(): void
    {
        EquipoInterno::olvidar();
        PersonaActual::olvidar();
        Tenancy::olvidar();
    }
}
