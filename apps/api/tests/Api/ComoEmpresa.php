<?php

namespace Tests\Api;

use Closure;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class ComoEmpresa
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $id): Response
    {
        Tenancy::fijar((int) $id);
        if (Auth::id() !== null) {
            PersonaActual::fijar((int) Auth::id());
        }

        return $siguiente($peticion);
    }
}
