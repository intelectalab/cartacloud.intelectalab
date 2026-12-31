<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Sincronizacion\EstadoDeComanda;

final class ComandasRecibidas
{
    /** @param  array<string, mixed>  $datos */
    public static function guardar(int $localId, array $datos): bool
    {
        $creadas = DB::table('comanda')->insertOrIgnore([
            'id' => $datos['comanda_id'], 'tenant_id' => Tenancy::actual(), 'local_id' => $localId, 'venta_id' => $datos['venta_id'],
            'area_preparacion_id' => $datos['area_preparacion_id'], 'tanda' => $datos['tanda'], 'es_anadido' => $datos['es_anadido'] ?? false,
            'es_anulacion' => $datos['es_anulacion'] ?? false, 'mesa_texto' => $datos['mesa_texto'] ?? null, 'mozo_id' => $datos['mozo_id'] ?? null,
            'enviada_en' => $datos['enviada_en'], 'estado' => $datos['estado'], 'listo_en' => $datos['listo_en'] ?? null, 'entregado_en' => $datos['entregado_en'] ?? null,
        ]);
        if ($creadas === 0) {
            return self::avanzar($localId, $datos);
        }
        DB::table('comanda_item')->insert(array_map(fn (array $item): array => [
            'id' => $item['id'], 'tenant_id' => Tenancy::actual(), 'comanda_id' => $datos['comanda_id'], 'venta_detalle_id' => $item['linea_id'],
            'cantidad_mil' => $item['cantidad_mil'], 'texto' => $item['texto'], 'modificadores' => self::lista($item['modificadores'] ?? []),
        ], $datos['items']));

        return true;
    }

    /** @param  array<string, mixed>  $datos */
    private static function avanzar(int $localId, array $datos): bool
    {
        $guardada = self::una($localId, $datos)->lockForUpdate()->first();
        if ($guardada === null) {
            return false;
        }
        $nuevo = EstadoDeComanda::from($datos['estado']);
        if ($nuevo->vaDespuesDe(EstadoDeComanda::from($guardada->estado))) {
            self::una($localId, $datos)->update([
                'estado' => $nuevo->value, 'listo_en' => $guardada->listo_en ?? $datos['listo_en'] ?? null,
                'entregado_en' => $guardada->entregado_en ?? $datos['entregado_en'] ?? null,
            ]);
        }

        return true;
    }

    /** @param  array<string, mixed>  $datos */
    private static function una(int $localId, array $datos): Builder
    {
        return DB::table('comanda')->where('tenant_id', Tenancy::actual())->where('local_id', $localId)
            ->where('id', $datos['comanda_id'])->where('venta_id', $datos['venta_id']);
    }

    /** @param  list<string>  $textos */
    private static function lista(array $textos): ?string
    {
        return $textos === [] ? null : '{'.implode(',', array_map(fn (string $texto): string => '"'.addcslashes($texto, '"\\').'"', $textos)).'}';
    }
}
