<?php

namespace Tests\Permisos\Servidor;

use Closure;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ComoPersona
{
    public static ?int $empresaId = null;

    public static ?int $personaId = null;

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        Tenancy::fijar((int) self::$empresaId);
        if (self::$personaId !== null) {
            PersonaActual::fijar(self::$personaId);
        }

        return $siguiente($peticion);
    }
}
