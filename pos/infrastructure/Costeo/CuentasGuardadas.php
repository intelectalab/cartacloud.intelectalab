<?php

namespace Pos\Infrastructure\Costeo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Permisos\Persona;

final class CuentasGuardadas
{
    /** @return Builder<CuentaPorPagar> */
    public function listado(?int $localId): Builder
    {
        return CuentaPorPagar::query()->select('cuenta_por_pagar.*')
            ->selectSub(Proveedor::query()->select('razon_social')->whereColumn('proveedor.id', 'cuenta_por_pagar.proveedor_id'), 'proveedor')
            ->selectSub(Recepcion::query()->select('doc_proveedor')->whereColumn('recepcion.id', 'cuenta_por_pagar.recepcion_id'), 'doc_proveedor')
            ->when($localId !== null, fn (Builder $cuentas) => $cuentas->where('local_id', $localId));
    }

    /**
     * @param  Builder<CuentaPorPagar>  $cuentas
     * @return Builder<CuentaPorPagar>
     */
    public static function estado(Builder $cuentas, string $hoy): Builder
    {
        return $cuentas->selectRaw("case when saldo_cent = 0 then 'pagada' when vence_en < ?::date then 'vencida' else 'por_pagar' end", [$hoy]);
    }

    /**
     * @param  Builder<CuentaPorPagar>  $cuentas
     * @return Builder<CuentaPorPagar>
     */
    public static function enEstado(Builder $cuentas, string $estado, string $hoy): Builder
    {
        return match ($estado) {
            'pagada' => $cuentas->where('saldo_cent', 0),
            'vencida' => $cuentas->where('saldo_cent', '>', 0)->where('vence_en', '<', $hoy),
            default => $cuentas->where('saldo_cent', '>', 0),
        };
    }

    /** @return list<array{proveedor_id: int, proveedor: string, saldo_cent: int, vencido_cent: int, cuentas: int, vence_en: string|null}> */
    public function saldos(int $localId): array
    {
        $filas = CuentaPorPagar::query()->where('local_id', $localId)->where('saldo_cent', '>', 0)
            ->join('proveedor', fn ($union) => $union->on('proveedor.tenant_id', 'cuenta_por_pagar.tenant_id')->on('proveedor.id', 'cuenta_por_pagar.proveedor_id'))
            ->groupBy('proveedor.id', 'proveedor.razon_social')->orderByDesc('saldo')->orderBy('proveedor.razon_social')
            ->select('proveedor.id as proveedor', 'proveedor.razon_social')
            ->selectRaw('sum(saldo_cent)::bigint as saldo, coalesce(sum(saldo_cent) filter (where vence_en < ?), 0)::bigint as vencido, count(*) as cuentas, min(vence_en)::text as proximo', [Calendario::diaOperativo($localId)])
            ->toBase()->get();

        return array_values($filas->map(fn (object $fila): array => [
            'proveedor_id' => $fila->proveedor, 'proveedor' => $fila->razon_social, 'saldo_cent' => $fila->saldo,
            'vencido_cent' => $fila->vencido, 'cuentas' => $fila->cuentas, 'vence_en' => $fila->proximo,
        ])->all());
    }

    /** @return Builder<PagoAProveedor> */
    public function pagos(int $cuentaId): Builder
    {
        $persona = fn (string $columna) => Persona::query()->select('nombre')->whereColumn('usuario.id', $columna);

        return PagoAProveedor::query()->where('cuenta_por_pagar_id', $cuentaId)->orderBy('pagado_en')->orderBy('id')->select('pago_proveedor.*')
            ->selectSub($persona('pago_proveedor.registrado_por'), 'registro')
            ->selectSub($persona('pago_proveedor.anulado_por'), 'anulo')
            ->selectSub(Caja::query()->select('caja.nombre')
                ->join('turno_caja', fn ($union) => $union->on('turno_caja.tenant_id', 'caja.tenant_id')->on('turno_caja.caja_id', 'caja.id'))
                ->join('caja_movimiento', fn ($union) => $union->on('caja_movimiento.tenant_id', 'turno_caja.tenant_id')->on('caja_movimiento.turno_id', 'turno_caja.id'))
                ->whereColumn('caja_movimiento.id', 'pago_proveedor.caja_movimiento_id'), 'caja');
    }

    /** @return list<array{turno_id: string, caja: string, abrio: string|null}> */
    public function cajasAbiertas(int $localId): array
    {
        return array_values(TurnoDeCaja::query()->where('turno_caja.local_id', $localId)->where('turno_caja.estado', EstadoDelTurno::Abierto->value)
            ->select('turno_caja.id')
            ->selectSub(Caja::query()->select('nombre')->whereColumn('caja.id', 'turno_caja.caja_id'), 'caja')
            ->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', 'turno_caja.abierto_por'), 'abrio')
            ->orderBy(DB::raw('caja'))->orderBy('turno_caja.id')->toBase()->get()
            ->map(fn (object $turno): array => ['turno_id' => $turno->id, 'caja' => $turno->caja, 'abrio' => $turno->abrio])->all());
    }
}
