<?php

namespace Core\Auth\Interno;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;

final class EquipoInterno
{
    private static ?int $operadorId = null;

    private static bool $activo = false;

    public static function fijar(int $operadorId): void
    {
        self::$operadorId = $operadorId;
        self::marcar(true);
    }

    public static function olvidar(): void
    {
        self::$operadorId = null;
        if (self::$activo) {
            self::marcar(false);
        }
    }

    public static function exigir(): int
    {
        return self::$operadorId ?? throw new AuthenticationException;
    }

    public static function id(): ?int
    {
        return self::$operadorId;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $accion
     * @return T
     */
    public static function ejecutar(Closure $accion): mixed
    {
        $antes = self::$activo;
        self::marcar(true);
        try {
            return $accion();
        } finally {
            self::marcar($antes);
        }
    }

    private static function marcar(bool $activo): void
    {
        self::$activo = $activo;
        DB::select("select set_config('app.equipo_interno', ?, false)", [$activo ? 'si' : '']);
    }
}
