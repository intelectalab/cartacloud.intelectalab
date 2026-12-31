<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Caja\DiaOperativo;
use Pos\Infrastructure\Permisos\Local;

final class Calendario
{
    public const string ZONA = 'America/Lima';

    public static function hoy(): string
    {
        return DiaOperativo::fechaDeEmision(new DateTimeImmutable, self::ZONA);
    }

    public static function diaOperativo(int $localId): string
    {
        return DiaOperativo::de(
            new DateTimeImmutable,
            self::ZONA,
            (string) Local::query()->findOrFail($localId)->getAttribute('hora_corte'),
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @param  literal-string  $columna
     */
    public static function enPeriodo(Builder $consulta, string $columna, int $localId, ?string $desde, ?string $hasta): void
    {
        $limite = "((?::date + ?::int + (select hora_corte from local where tenant_id = ? and id = ?)) at time zone '".self::ZONA."')";
        $local = [Tenancy::actual(), $localId];
        if ($desde !== null) {
            $consulta->whereRaw("$columna >= $limite", [$desde, 0, ...$local]);
        }
        if ($hasta !== null) {
            $consulta->whereRaw("$columna < $limite", [$hasta, 1, ...$local]);
        }
    }
}
