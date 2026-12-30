<?php

namespace Tests\Api;

use Closure;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ComoEmpresa
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $id): Response
    {
        Tenancy::fijar((int) $id);

        return $siguiente($peticion);
    }
}
