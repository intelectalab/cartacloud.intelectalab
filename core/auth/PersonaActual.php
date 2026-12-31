<?php

namespace Core\Auth;

use Illuminate\Auth\AuthenticationException;

final class PersonaActual
{
    private static ?int $id = null;

    public static function fijar(int $id): void
    {
        self::$id = $id;
    }

    public static function olvidar(): void
    {
        self::$id = null;
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function exigir(): int
    {
        return self::$id ?? throw new AuthenticationException;
    }
}
