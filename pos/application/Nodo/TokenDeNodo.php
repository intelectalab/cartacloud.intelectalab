<?php

namespace Pos\Application\Nodo;

use Core\Auth\Acceso\Token;
use Core\Auth\Tenancy\Tenancy;
use Pos\Infrastructure\Nodo\Nodo;
use SensitiveParameter;

final readonly class TokenDeNodo
{
    public static function nuevo(string $nodoId): string
    {
        return 'nodo_'.implode('_', [Tenancy::actual(), $nodoId, Token::nuevo()]);
    }

    public static function duenoDe(#[SensitiveParameter] string $token): ?Nodo
    {
        if (preg_match('/\Anodo_([1-9]\d{0,17})_([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})_[0-9a-f]{64}\z/', $token, $partes) !== 1) {
            return null;
        }
        Tenancy::fijar((int) $partes[1]);
        $nodo = Nodo::query()->find($partes[2]);

        return $nodo !== null && hash_equals($nodo->token_hash, Token::resumen($token)) ? $nodo : null;
    }
}
