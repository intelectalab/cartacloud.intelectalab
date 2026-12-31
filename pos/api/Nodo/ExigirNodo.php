<?php

namespace Pos\Api\Nodo;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use LogicException;
use Pos\Application\Nodo\ErrorDeNodo;
use Pos\Application\Nodo\TokenDeNodo;
use Pos\Infrastructure\Nodo\Nodo;
use Symfony\Component\HttpFoundation\Response;

final readonly class ExigirNodo implements AuthenticatesRequests
{
    public const string AUNQUE_ESTE_RETIRADO = self::class.':aunque_este_retirado';

    private const string ATRIBUTO = 'nodo';

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $modo = ''): Response
    {
        $nodo = TokenDeNodo::duenoDe((string) $peticion->bearerToken()) ?? throw new AuthenticationException;
        if ($nodo->revocado_en !== null && $modo !== 'aunque_este_retirado') {
            throw ErrorDeNodo::NodoRevocado->problema();
        }
        $peticion->attributes->set(self::ATRIBUTO, $nodo);

        return $siguiente($peticion);
    }

    public static function de(Request $peticion): Nodo
    {
        $nodo = $peticion->attributes->get(self::ATRIBUTO);

        return $nodo instanceof Nodo ? $nodo : throw new LogicException('La ruta no exige el programa del local.');
    }
}
