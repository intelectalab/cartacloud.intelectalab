<?php

namespace Pos\Application\Sincronizacion;

use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Application\Clientes\TarjetasDeRegalo;
use Pos\Domain\Caja\FormaDePago;
use Pos\Infrastructure\Clientes\MovimientoDeTarjeta;
use Pos\Infrastructure\Clientes\TarjetaDeRegalo;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class PagosConTarjeta
{
    /** @param  list<array<string, mixed>>  $pagos */
    public function consumir(int $localId, string $ventaId, array $pagos): void
    {
        foreach ($pagos as $pago) {
            if ($pago['forma'] !== FormaDePago::TarjetaRegalo->value) {
                continue;
            }
            $motivo = $this->consumirUno($pago);
            if ($motivo !== null) {
                BandejaDeRevision::anotar(TipoDeRevision::TarjetaDeRegalo, $localId, 'venta', $ventaId, [
                    'motivo' => $motivo, 'pagos' => [['id' => $pago['id'], 'monto_cent' => $pago['monto_cent']]],
                ]);
            }
        }
    }

    public function devolver(string $ventaId): void
    {
        $consumos = MovimientoDeTarjeta::query()->where('tipo', 'consumo')->whereIn('venta_pago_id', self::pagos()->select('id')->where('venta_id', $ventaId))->orderBy('tarjeta_id')->get();
        foreach ($consumos as $consumo) {
            $tarjeta = TarjetaDeRegalo::query()->whereKey($consumo->tarjeta_id)->lockForUpdate()->firstOrFail();
            $tarjeta->update(['saldo_cent' => $tarjeta->saldo_cent - $consumo->monto_cent]);
            MovimientoDeTarjeta::query()->create(['tarjeta_id' => $tarjeta->id, 'tipo' => 'ajuste', 'monto_cent' => -$consumo->monto_cent]);
        }
    }

    /** @param  array<string, mixed>  $pago */
    private function consumirUno(array $pago): int|string|null
    {
        if (! isset($pago['tarjeta_codigo'])) {
            return 'sin_codigo';
        }
        $sinRed = (bool) ($pago['tarjeta_sin_red'] ?? false);
        try {
            $consumo = TarjetasDeRegalo::consumir($pago['tarjeta_codigo'], $pago['monto_cent'], $pago['id'], $pago['id'], $sinRed);
        } catch (Problema $problema) {
            return $problema->codigo->value;
        }
        self::pagos()->where('id', $pago['id'])->update(['tarjeta_regalo_id' => $consumo->tarjeta_id]);

        return null;
    }

    private static function pagos(): Builder
    {
        return DB::table('venta_pago')->where('tenant_id', Tenancy::actual());
    }
}
