<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Sincronizacion\ExplicacionDeRevision;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final class RevisionesGuardadas
{
    public const string CAJA = <<<'SQL'
        (case
            when bandeja_revision.referencia_tipo in ('venta', 'comprobantes_de_venta')
                then (select v.caja_id from venta v where v.tenant_id = bandeja_revision.tenant_id and v.id::text = bandeja_revision.referencia_id limit 1)
            when bandeja_revision.referencia_tipo = 'comprobante'
                then (select s.caja_id from comprobante c join serie_comprobante s on s.tenant_id = c.tenant_id and s.id = c.serie_id
                    where c.tenant_id = bandeja_revision.tenant_id and c.id::text = bandeja_revision.referencia_id)
            when bandeja_revision.referencia_tipo = 'turno_caja'
                then (select t.caja_id from turno_caja t where t.tenant_id = bandeja_revision.tenant_id and t.id::text = bandeja_revision.referencia_id)
            when bandeja_revision.referencia_tipo = 'dispositivo'
                then (select d.caja_id from dispositivo d where d.tenant_id = bandeja_revision.tenant_id and d.id::text = bandeja_revision.referencia_id)
            when bandeja_revision.detalle->>'origen_tipo' = 'venta'
                then (select v.caja_id from venta v where v.tenant_id = bandeja_revision.tenant_id and v.id::text = bandeja_revision.detalle->>'origen_id' limit 1)
            else (select d.caja_id from dispositivo d where d.tenant_id = bandeja_revision.tenant_id and d.id::text = bandeja_revision.detalle->>'dispositivo_id')
        end)
        SQL;

    /** @return Builder<Revision> */
    public function listado(?int $localId): Builder
    {
        $insumo = fn (string $columna) => Insumo::query()->select($columna)->whereRaw('insumo.id::text = bandeja_revision.referencia_id')
            ->whereRaw("bandeja_revision.referencia_tipo = 'insumo'");

        return Revision::query()->select('bandeja_revision.*')
            ->selectSub(Local::query()->select('nombre')->whereColumn('local.id', 'bandeja_revision.local_id'), 'local')
            ->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', 'bandeja_revision.resuelto_por'), 'resolvio')
            ->selectSub(Persona::query()->select('nombre')->whereRaw("usuario.id::text = coalesce(bandeja_revision.detalle->>'usuario_id', bandeja_revision.detalle->>'autorizado_por')"), 'persona')
            ->selectSub(DB::table('capacidad')->select('descripcion')->whereRaw("capacidad.codigo = bandeja_revision.detalle->>'capacidad'"), 'permiso')
            ->selectSub($insumo('nombre'), 'insumo')
            ->selectSub($insumo('unidad_consumo'), 'unidad')
            ->when($localId !== null, fn (Builder $filas) => $filas->where('local_id', $localId));
    }

    public static function explicar(Revision $revision): ExplicacionDeRevision
    {
        return ExplicacionDeRevision::de($revision->tipo, $revision->referencia_tipo, $revision->detalle, [
            'persona' => self::texto($revision, 'persona'),
            'permiso' => self::texto($revision, 'permiso'),
            'insumo' => self::texto($revision, 'insumo'),
            'unidad' => self::texto($revision, 'unidad'),
        ]);
    }

    /** @return array<string, int> */
    public function pendientesPorTipo(?int $localId): array
    {
        return array_map(intval(...), Revision::query()->whereNull('resuelto_en')
            ->when($localId !== null, fn (Builder $filas) => $filas->where('local_id', $localId))
            ->groupBy('tipo')->orderBy('tipo')->selectRaw('tipo, count(*) as cantidad')->pluck('cantidad', 'tipo')->all());
    }

    /** @return array{venta: array<string, mixed>|null, equipo: string|null, turno_id: string|null, insumo_id: int|null} */
    public function contexto(Revision $revision): array
    {
        $detalle = $revision->detalle;
        $venta = $this->venta($revision);
        $turnoId = $revision->referencia_tipo === 'turno_caja' ? $revision->referencia_id : ($detalle['turno_id'] ?? $venta['turno_id'] ?? null);
        $equipoId = $revision->referencia_tipo === 'dispositivo' ? $revision->referencia_id : ($detalle['dispositivo_id'] ?? null);

        return [
            'venta' => $venta === null ? null : array_diff_key($venta, ['turno_id' => true]),
            'equipo' => Str::isUuid($equipoId) ? Dispositivo::query()->whereKey($equipoId)->value('nombre') : null,
            'turno_id' => Str::isUuid($turnoId) ? TurnoDeCaja::query()->whereKey($turnoId)->value('id') : null,
            'insumo_id' => $revision->referencia_tipo === 'insumo' ? Insumo::query()->whereKey((int) $revision->referencia_id)->value('id') : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function venta(Revision $revision): ?array
    {
        $ventaId = match ($revision->referencia_tipo) {
            'venta', 'comprobantes_de_venta' => $revision->referencia_id,
            'comprobante' => ComprobanteRecibido::query()->whereKey($revision->referencia_id)->value('venta_id'),
            'item_anulacion' => DB::table('item_anulacion')->where('item_anulacion.tenant_id', Tenancy::actual())->where('item_anulacion.id', $revision->referencia_id)
                ->join('venta_detalle', fn ($union) => $union->on('venta_detalle.tenant_id', 'item_anulacion.tenant_id')->on('venta_detalle.id', 'item_anulacion.venta_detalle_id'))
                ->value('venta_detalle.venta_id'),
            default => ($revision->detalle['origen_tipo'] ?? null) === 'venta' ? $revision->detalle['origen_id'] : null,
        };
        $venta = Str::isUuid($ventaId) ? VentaRecibida::query()->whereKey($ventaId)->first() : null;
        if ($venta === null) {
            return null;
        }

        return [
            'numero_pedido' => $venta->getAttribute('numero_pedido'),
            'caja' => Caja::query()->whereKey($venta->caja_id)->value('nombre'),
            'cajero' => Persona::query()->whereKey($venta->getAttribute('cajero_id'))->value('nombre'),
            'cobrada_en' => $venta->cobrada_en,
            'total_cent' => $venta->total_cent,
            'estado' => $venta->getAttribute('estado'),
            'comprobantes' => ComprobanteRecibido::query()->where('venta_id', $venta->id)->orderBy('emitido_en')->orderBy('correlativo')
                ->get(['serie', 'correlativo'])->map(fn (ComprobanteRecibido $comprobante): string => $comprobante->getAttribute('serie').'-'.str_pad((string) $comprobante->getAttribute('correlativo'), 8, '0', STR_PAD_LEFT))->all(),
            'turno_id' => $venta->turno_id,
        ];
    }

    private static function texto(Revision $revision, string $columna): ?string
    {
        $valor = $revision->getAttribute($columna);

        return is_string($valor) ? $valor : null;
    }
}
