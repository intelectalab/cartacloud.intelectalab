<?php

namespace Core\Auth\Tenancy;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Tenancy
{
    private const string TRANSACCION_INVALIDA = '25P02';

    private static ?int $tenantId = null;

    public static function fijar(int $tenantId): void
    {
        if ($tenantId < 1) {
            throw new InvalidArgumentException("El identificador de empresa $tenantId no es válido.");
        }

        self::cambiar($tenantId);
    }

    public static function olvidar(): void
    {
        self::cambiar(null);
    }

    public static function actual(): int
    {
        return self::$tenantId ?? throw new TenantNoFijado;
    }

    public static function estaFijado(): bool
    {
        return self::$tenantId !== null;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $accion
     * @return T
     */
    public static function ejecutarComo(int $tenantId, Closure $accion): mixed
    {
        $anterior = self::$tenantId;
        try {
            self::fijar($tenantId);

            return $accion();
        } finally {
            self::cambiar($anterior);
        }
    }

    public static function sincronizar(Connection $conexion): void
    {
        if ($conexion->getName() !== DB::getDefaultConnection()) {
            return;
        }

        try {
            $conexion->select("select set_config('app.tenant_id', ?, false)", [(string) self::$tenantId]);
        } catch (QueryException $error) {
            if ($error->getCode() !== self::TRANSACCION_INVALIDA) {
                throw $error;
            }
        }
    }

    private static function cambiar(?int $tenantId): void
    {
        self::$tenantId = $tenantId;

        $conexion = DB::getConnections()[DB::getDefaultConnection()] ?? null;
        if ($conexion !== null) {
            self::sincronizar($conexion);
        }
    }
}
