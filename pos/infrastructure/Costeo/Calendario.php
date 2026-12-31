<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Caja\DiaOperativo;
use Pos\Infrastructure\Permisos\Local;

final class Calendario
{
    public const string ZONA = 'America/Lima';

    public static function hoy(): string
    {
        return DiaOperativo::fechaDeEmision(now()->toDateTimeImmutable(), self::ZONA);
    }

    public static function diaOperativo(int $localId): string
    {
        return DiaOperativo::de(
            now()->toDateTimeImmutable(),
            self::ZONA,
            (string) Local::query()->findOrFail($localId)->getAttribute('hora_corte'),
        );
    }

    public static function diaOperativoDe(?int $localId): string
    {
        if ($localId !== null) {
            return self::diaOperativo($localId);
        }
        $ultimoCorte = Local::query()->where('activo', true)->max('hora_corte');

        return DiaOperativo::de(now()->toDateTimeImmutable(), self::ZONA, is_string($ultimoCorte) ? $ultimoCorte : '00:00:00');
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @param  literal-string  $columna
     * @param  literal-string  $columnaDeLocal
     */
    public static function enPeriodo(Builder $consulta, string $columna, ?int $localId, ?string $desde, ?string $hasta, string $columnaDeLocal = 'local_id'): void
    {
        $local = $localId === null ? [Tenancy::actual()] : [Tenancy::actual(), $localId];
        $suyo = $localId === null ? $columnaDeLocal : '?';
        $limite = "((?::date + ?::int + (select hora_corte from local where tenant_id = ? and id = $suyo)) at time zone '".self::ZONA."')";
        if ($desde !== null) {
            $consulta->whereRaw("$columna >= $limite", [$desde, 0, ...$local]);
        }
        if ($hasta !== null) {
            $consulta->whereRaw("$columna < $limite", [$hasta, 1, ...$local]);
        }
    }
}
