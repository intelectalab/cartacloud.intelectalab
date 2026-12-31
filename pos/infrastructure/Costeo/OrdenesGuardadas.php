<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\EstadoDeOrden;
use Pos\Infrastructure\Permisos\Persona;

final class OrdenesGuardadas
{
    public const string TOTAL = <<<'SQL'
        (select coalesce(sum(round(l.cantidad_compra_mil::numeric * l.precio_unit_cent / 1000)), 0)::bigint from orden_compra_linea l
            where l.tenant_id = orden_compra.tenant_id and l.orden_compra_id = orden_compra.id and l.retirada_en is null)
        SQL;

    /** @return Builder<OrdenDeCompra> */
    public function listado(int $localId): Builder
    {
        return OrdenDeCompra::query()->select('orden_compra.*')
            ->selectSub(Proveedor::query()->select('razon_social')->whereColumn('proveedor.id', 'orden_compra.proveedor_id'), 'proveedor')
            ->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', 'orden_compra.creado_por'), 'pidio')
            ->selectRaw(self::TOTAL.' as total_cent')
            ->selectSub(LineaDeOrden::query()->selectRaw('count(*)')->whereColumn('orden_compra_id', 'orden_compra.id')->whereNull('retirada_en'), 'lineas')
            ->where('local_id', $localId);
    }

    public function siguienteNumero(): int
    {
        DB::select("select pg_advisory_xact_lock(hashtextextended('orden_compra:' || ?::text, 0))", [Tenancy::actual()]);

        return (int) OrdenDeCompra::query()->max('numero') + 1;
    }

    public function bloquear(int $id): OrdenDeCompra
    {
        return OrdenDeCompra::query()->lockForUpdate()->findOrFail($id);
    }

    /** @return Collection<int, LineaDeOrden> */
    public function lineas(int $ordenId): Collection
    {
        return LineaDeOrden::query()->where('orden_compra_id', $ordenId)->whereNull('retirada_en')->orderBy('id')->get();
    }

    /** @return array<int, int> */
    public function recibido(int $ordenId): array
    {
        return array_map(intval(...), LineaDeRecepcion::query()
            ->whereIn('recepcion_id', Recepcion::query()->select('id')->where('orden_compra_id', $ordenId))
            ->groupBy('insumo_id')->selectRaw('insumo_id, sum(cantidad_compra_mil)::bigint as cantidad')->pluck('cantidad', 'insumo_id')->all());
    }

    public function actualizarEstado(int $ordenId): EstadoDeOrden
    {
        $pedido = array_map(intval(...), $this->lineas($ordenId)->pluck('cantidad_compra_mil', 'insumo_id')->all());
        $estado = EstadoDeOrden::segun($pedido, $this->recibido($ordenId));
        OrdenDeCompra::query()->whereKey($ordenId)->update(['estado' => $estado->value]);

        return $estado;
    }
}
