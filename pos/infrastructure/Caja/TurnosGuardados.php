<?php

namespace Pos\Infrastructure\Caja;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Caja\Arqueo;
use Pos\Domain\Caja\CuentaPorCobrar;
use Pos\Domain\Caja\DiferenciaPorForma;
use Pos\Domain\Caja\EsperadoDelTurno;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Caja\FormaDePago;
use Pos\Domain\Caja\MovimientoDeCaja;
use Pos\Domain\Caja\Pago;
use Pos\Domain\Caja\TipoDeMovimiento;
use Pos\Domain\Permisos\Capacidad;

final class TurnosGuardados
{
    public function bloquear(string $id): TurnoDeCaja
    {
        return TurnoDeCaja::query()->lockForUpdate()->findOrFail($id);
    }

    /** @return list<CuentaPorCobrar> */
    public function cuentasPorCobrar(TurnoDeCaja $turno): array
    {
        $ventas = $this->tabla('venta')
            ->leftJoin('mesa', fn (JoinClause $union) => $union->on('mesa.tenant_id', 'venta.tenant_id')->on('mesa.id', 'venta.mesa_id'))
            ->leftJoin('ambiente', fn (JoinClause $union) => $union->on('ambiente.tenant_id', 'mesa.tenant_id')->on('ambiente.id', 'mesa.ambiente_id'))
            ->where('venta.estado', 'abierta')
            ->where(fn (Builder $cuenta) => $cuenta
                ->where('ambiente.caja_id', $turno->caja_id)
                ->orWhere(fn (Builder $sinMesa) => $sinMesa->whereNull('venta.mesa_id')
                    ->where(fn (Builder $propia) => $propia->where('venta.caja_id', $turno->caja_id)->orWhere('venta.turno_id', $turno->id))))
            ->orderBy('venta.abierta_en')->orderBy('venta.id')
            ->get(['venta.id', 'venta.numero_pedido', 'venta.total_cent', 'mesa.numero', 'ambiente.nombre']);

        return array_values($ventas->map(fn (object $venta): CuentaPorCobrar => new CuentaPorCobrar(
            $venta->id,
            $venta->numero === null ? null : "Mesa $venta->numero ($venta->nombre)",
            $venta->total_cent,
            $venta->numero_pedido,
        ))->all());
    }

    /** @return array<string, int> */
    public function esperado(TurnoDeCaja $turno): array
    {
        $pagos = $this->tabla('venta_pago')
            ->join('venta', fn (JoinClause $union) => $union->on('venta.tenant_id', 'venta_pago.tenant_id')
                ->on('venta.id', 'venta_pago.venta_id')->on('venta.dia_operativo', 'venta_pago.dia_operativo'))
            ->where('venta.turno_id', $turno->id)
            ->where(fn (Builder $cuenta) => $cuenta->where('venta.estado', '<>', 'anulada')->orWhereColumn('venta.anulado_turno_id', '<>', 'venta.turno_id'))
            ->groupBy('venta_pago.forma')
            ->get(['venta_pago.forma', DB::raw('sum(venta_pago.monto_cent)::bigint as monto_cent')]);
        $movimientos = $this->tabla('caja_movimiento')->where('turno_id', $turno->id)->get(['tipo', 'monto_cent', 'causa']);

        return EsperadoDelTurno::porForma(
            $turno->fondo_cent,
            array_values($pagos->map(fn (object $pago): Pago => new Pago(FormaDePago::from($pago->forma), $pago->monto_cent))->all()),
            array_values($movimientos->map(fn (object $movimiento): MovimientoDeCaja => new MovimientoDeCaja(
                TipoDeMovimiento::from($movimiento->tipo), $movimiento->monto_cent, $movimiento->causa,
            ))->all()),
        );
    }

    public function declaracionesDe(TurnoDeCaja $turno): int
    {
        return DeclaracionDeArqueo::query()->where('turno_id', $turno->id)->count();
    }

    public function quienAutorizo(TurnoDeCaja $turno, string $autorizacionId): ?int
    {
        $persona = $this->tabla('autorizacion')->where([
            'id' => $autorizacionId, 'local_id' => $turno->local_id, 'capacidad' => Capacidad::TurnoCerrarConFaltante->value,
            'objeto_tipo' => 'turno_caja', 'objeto_id' => $turno->id,
        ])->value('autorizado_por');

        return is_int($persona) ? $persona : null;
    }

    public function guardarDeclaracion(TurnoDeCaja $turno, int $numero, Arqueo $arqueo, int $personaId, ?string $autorizacionId, ?string $id = null, ?string $en = null): void
    {
        DeclaracionDeArqueo::query()->create([
            ...($id === null ? [] : ['id' => $id]),
            'turno_id' => $turno->id, 'numero' => $numero, 'declarado_por' => $personaId,
            'declarado_en' => $en ?? DB::raw('now()'), 'autorizacion_id' => $autorizacionId,
        ]);
        DB::table('arqueo_detalle')->insert(array_map(fn (DiferenciaPorForma $linea): array => [
            'tenant_id' => Tenancy::actual(), 'turno_id' => $turno->id, 'numero' => $numero, 'forma_pago' => $linea->forma->value,
            'declarado_cent' => $linea->declaradoCent, 'esperado_cent' => $linea->esperadoCent,
        ], $arqueo->porForma));
    }

    public function cerrar(TurnoDeCaja $turno, EstadoDelTurno $estado, Arqueo $arqueo, int $personaId, ?string $autorizacionId, ?string $en = null): void
    {
        $turno->update([
            'estado' => $estado, 'cerrado_por' => $personaId, 'cerrado_en' => $en ?? DB::raw('now()'), 'autorizacion_id' => $autorizacionId,
            'esperado_cent' => $arqueo->esperadoCent, 'declarado_cent' => $arqueo->declaradoCent, 'diferencia_cent' => $arqueo->diferenciaCent,
        ]);
    }

    private function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where("$tabla.tenant_id", Tenancy::actual());
    }
}
