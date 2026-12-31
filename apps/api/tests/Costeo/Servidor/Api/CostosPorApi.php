<?php

namespace Tests\Costeo\Servidor\Api;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\Local;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;

final class CostosPorApi
{
    public const array POLLO = [
        'nombre' => 'Pollo', 'unidad_compra' => 'kg', 'unidad_consumo' => 'g', 'factor_conversion' => 1000, 'modo_descarga' => 'receta',
    ];

    public static function pedir(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
    {
        $uri = $metodo === 'GET' && $datos !== [] ? "v1/$ruta?".http_build_query($datos) : "v1/$ruta";

        return test()->withToken(Entrada::token($quien))->json($metodo, $uri, $metodo === 'GET' ? [] : $datos, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    public static function equipo(EmpresaDePrueba $empresa): int
    {
        $surco = Tenancy::ejecutarComo($empresa->id, function () use ($empresa): int {
            DB::table('empresa_regimen')->insert(['tenant_id' => $empresa->id, 'regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01']);

            return Local::query()->create(['nombre' => 'Surco', 'direccion' => 'x'])->id;
        });
        Entrada::persona($empresa->id, 'Ana', RolDeFabrica::Administrador);
        Entrada::persona($empresa->id, 'Sara', RolDeFabrica::Supervisor, $empresa->localId);
        Entrada::persona($empresa->id, 'Coco', RolDeFabrica::Cocina, $empresa->localId);
        Entrada::persona($empresa->id, 'Memo', RolDeFabrica::Mozo, $empresa->localId);
        Entrada::persona($empresa->id, 'Nora', RolDeFabrica::Administrador, $surco);

        return $surco;
    }

    /** @param  array<string, mixed>  $cambios */
    public static function insumo(array $cambios = []): int
    {
        return self::pedir('POST', 'insumos', [...self::POLLO, ...$cambios])->assertCreated()->json('id');
    }

    public static function proveedor(string $nombre = 'Avícola San Juan'): int
    {
        return self::pedir('POST', 'proveedores', ['razon_social' => $nombre])->assertCreated()->json('id');
    }

    public static function comprar(int $localId, int $insumoId, int $precioCent, int $cantidadMil = 10000, ?int $proveedorId = null, string $quien = 'Ana'): TestResponse
    {
        return self::pedir('POST', 'recepciones', [
            'local_id' => $localId, 'proveedor_id' => $proveedorId ?? self::proveedor(), 'tipo_comprobante' => 'boleta', 'doc_proveedor' => 'B001-1',
            'lineas' => [['insumo_id' => $insumoId, 'cantidad_compra_mil' => $cantidadMil, 'precio_unit_compra_cent' => $precioCent, 'igv_unit_compra_cent' => 0]],
        ], $quien);
    }

    /** @return list<string> */
    public static function bitacora(string $empiezaPor): array
    {
        return Tenancy::ejecutarComo(test()->a->id, fn (): array => DB::table('auditoria')->whereNotNull('objeto_tipo')->where('accion', 'like', "$empiezaPor%")->orderBy('id')->pluck('accion')->all());
    }
}
