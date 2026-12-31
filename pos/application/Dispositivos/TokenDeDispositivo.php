<?php

namespace Pos\Application\Dispositivos;

use Core\Auth\Acceso\Token;
use Core\Auth\Tenancy\Tenancy;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use SensitiveParameter;

final readonly class TokenDeDispositivo
{
    private const string PREFIJO = 'pos_';

    public static function nuevo(string $dispositivoId): string
    {
        return self::PREFIJO.implode('_', [Tenancy::actual(), $dispositivoId, Token::nuevo()]);
    }

    public static function parece(#[SensitiveParameter] string $token): bool
    {
        return str_starts_with($token, self::PREFIJO);
    }

    public static function duenoDe(#[SensitiveParameter] string $token): ?Dispositivo
    {
        if (preg_match('/\Apos_([1-9]\d{0,17})_([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})_[0-9a-f]{64}\z/', $token, $partes) !== 1) {
            return null;
        }
        Tenancy::fijar((int) $partes[1]);
        $dispositivo = Dispositivo::query()->find($partes[2]);

        return $dispositivo !== null && hash_equals($dispositivo->token_hash, Token::resumen($token)) ? $dispositivo : null;
    }
}
