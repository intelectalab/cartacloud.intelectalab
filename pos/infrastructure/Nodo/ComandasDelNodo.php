<?php

namespace Pos\Infrastructure\Nodo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Sincronizacion\ComandasRecibidas;

final class ComandasDelNodo
{
    /** @param  array<string, mixed>  $datos */
    public static function guardar(int $localId, array $datos): bool
    {
        $suya = fn (): Builder => self::tabla('comanda')->where('local_id', $localId)->where('id', $datos['comanda_id']);
        $suya()->update(['venta_id' => $datos['venta_id'], 'mesa_texto' => $datos['mesa_texto'] ?? null]);
        if (! ComandasRecibidas::guardar($localId, $datos)) {
            return false;
        }
        foreach (['recibida_en', 'en_preparacion_en'] as $momento) {
            if (isset($datos[$momento])) {
                $suya()->whereNull($momento)->update([$momento => $datos[$momento]]);
            }
        }

        return true;
    }

    /** @param  list<array{trabajo_id: string, comanda_id: string, intento: int, impresora_id?: int|null, resultado: string, error?: string|null, ocurrido_en: string}>  $impresiones */
    public static function anotarImpresiones(int $localId, array $impresiones): void
    {
        $comandas = self::tabla('comanda')->where('local_id', $localId)->whereIn('id', array_column($impresiones, 'comanda_id'))->pluck('id')->all();
        $impresoras = self::tabla('impresora')->where('local_id', $localId)->pluck('id')->all();
        $filas = [];
        foreach ($impresiones as $impresion) {
            if (in_array(strtolower($impresion['comanda_id']), $comandas, true)) {
                $impresora = $impresion['impresora_id'] ?? null;
                $filas[] = [
                    'tenant_id' => Tenancy::actual(), 'comanda_id' => $impresion['comanda_id'], 'trabajo_id' => $impresion['trabajo_id'], 'intento' => $impresion['intento'],
                    'impresora_id' => in_array($impresora, $impresoras, true) ? $impresora : null, 'resultado' => $impresion['resultado'],
                    'error' => $impresion['error'] ?? null, 'ocurrido_en' => $impresion['ocurrido_en'],
                ];
            }
        }
        DB::table('comanda_impresion')->insertOrIgnore($filas);
    }

    private static function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where('tenant_id', Tenancy::actual());
    }
}
