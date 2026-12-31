<?php

namespace Pos\Infrastructure\Personal;

use Core\Auth\Tenancy\Tenancy;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Personal\HorasDePersona;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final class PersonalDelLocal
{
    /** @return Builder<Persona> */
    public static function activo(?int $localId, bool $conLosDeTodaLaEmpresa): Builder
    {
        $consulta = Persona::query()->with('asignaciones')->where('activo', true);
        if ($localId === null) {
            return $consulta;
        }

        return $consulta->whereIn('id', AsignacionDeRol::query()->select('usuario_id')->whereNull('retirada_en')
            ->where(fn ($lugar) => $lugar->where('local_id', $localId)->when($conLosDeTodaLaEmpresa, fn ($otros) => $otros->orWhereNull('local_id'))));
    }

    public static function trabajaAhora(int $personaId, int $localId): bool
    {
        return Persona::query()->whereKey($personaId)->where('activo', true)->exists()
            && self::asignadas($personaId, $localId)->whereNull('retirada_en')->exists();
    }

    public static function trabajoAlgunaVez(int $personaId, int $localId): bool
    {
        return self::asignadas($personaId, $localId)->exists();
    }

    /**
     * @param  list<HorasDePersona>  $conHoras
     * @return list<int>
     */
    public static function enElPeriodo(Local $local, string $desde, string $hasta, array $conHoras): array
    {
        $limites = [Calendario::ZONA, $local->hora_corte];
        $asignados = AsignacionDeRol::query()->where('usuario_local.local_id', $local->id)
            ->join('usuario', fn ($union) => $union->on('usuario.tenant_id', 'usuario_local.tenant_id')->on('usuario.id', 'usuario_local.usuario_id'))
            ->whereRaw('((usuario_local.otorgada_en at time zone ?) - ?::time)::date <= ?', [...$limites, $hasta])
            ->whereRaw("coalesce(((least(usuario_local.retirada_en, usuario.desactivado_en) at time zone ?) - ?::time)::date, 'infinity') >= ?", [...$limites, $desde])
            ->pluck('usuario_local.usuario_id')->all();

        return array_values(array_unique([...$asignados, ...array_column($conHoras, 'personaId')]));
    }

    public static function pozoCent(TipoDeLiquidacion $tipo, int $localId, string $desde, string $hasta): int
    {
        return match ($tipo) {
            TipoDeLiquidacion::Recargo => self::sumar('venta', 'recargo_cent', $localId, $desde, $hasta),
            TipoDeLiquidacion::Propina => self::sumar('venta_pago', 'monto_cent', $localId, $desde, $hasta),
        };
    }

    public static function hayTurnosAbiertos(int $localId, string $desde, string $hasta): bool
    {
        return TurnoDeCaja::query()->where('local_id', $localId)->where('estado', 'abierto')
            ->whereBetween('dia_operativo', [$desde, $hasta])->exists();
    }

    /**
     * @param  list<int>  $personas
     * @return array<int, list<CostoPorHora>>
     */
    public static function costos(array $personas): array
    {
        $costos = [];
        foreach (CostoPorHora::query()->whereIn('usuario_id', $personas)->orderBy('vigente_desde')->orderBy('id')->get() as $costo) {
            $costos[$costo->usuario_id][] = $costo;
        }

        return $costos;
    }

    /** @param  list<CostoPorHora>  $costos */
    public static function costoEn(array $costos, DateTimeImmutable $momento): ?int
    {
        $vigente = array_find(array_reverse($costos), fn (CostoPorHora $costo): bool => $costo->vigente_desde <= $momento);

        return ($vigente ?? $costos[0] ?? null)?->costo_hora_cent;
    }

    private static function sumar(string $tabla, string $columna, int $localId, string $desde, string $hasta): int
    {
        $consulta = DB::table('venta')->where('venta.tenant_id', Tenancy::actual())->where('venta.estado', 'cobrada')
            ->whereBetween('venta.dia_operativo', [$desde, $hasta])->where('venta.local_id', $localId);
        if ($tabla === 'venta_pago') {
            $consulta->join('venta_pago', fn ($union) => $union->on('venta_pago.tenant_id', 'venta.tenant_id')
                ->on('venta_pago.venta_id', 'venta.id')->on('venta_pago.dia_operativo', 'venta.dia_operativo'))
                ->where('venta_pago.es_propina', true);
        }

        return (int) $consulta->sum("$tabla.$columna");
    }

    /** @return Builder<AsignacionDeRol> */
    private static function asignadas(int $personaId, int $localId): Builder
    {
        return AsignacionDeRol::query()->where('usuario_id', $personaId)
            ->where(fn ($lugar) => $lugar->where('local_id', $localId)->orWhereNull('local_id'));
    }
}
