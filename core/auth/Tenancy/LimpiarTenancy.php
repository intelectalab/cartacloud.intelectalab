<?php

namespace Core\Auth\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LimpiarTenancy
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        Tenancy::olvidar();
        try {
            return $siguiente($peticion);
        } finally {
            Tenancy::olvidar();
        }
    }
}
