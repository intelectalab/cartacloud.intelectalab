<?php

namespace Pos\Infrastructure\Permisos;

use SensitiveParameter;

final class PinGuardado
{
    private const int ITERACIONES = 600_000;

    private const int BYTES = 32;

    /** @return array{pin_hash: string, pin_sal: string, pin_iteraciones: int} */
    public static function crear(#[SensitiveParameter] string $pin): array
    {
        $sal = base64_encode(random_bytes(16));

        return ['pin_hash' => self::resumir($pin, $sal, self::ITERACIONES), 'pin_sal' => $sal, 'pin_iteraciones' => self::ITERACIONES];
    }

    public static function coincide(?Persona $persona, #[SensitiveParameter] string $pin): bool
    {
        $resumen = self::resumir($pin, $persona->pin_sal ?? '', $persona->pin_iteraciones ?? self::ITERACIONES);

        return $persona?->pin_hash !== null && hash_equals($persona->pin_hash, $resumen);
    }

    private static function resumir(#[SensitiveParameter] string $pin, string $sal, int $iteraciones): string
    {
        return base64_encode(hash_pbkdf2('sha256', $pin, (string) base64_decode($sal, true), max(1, $iteraciones), self::BYTES, true));
    }
}
