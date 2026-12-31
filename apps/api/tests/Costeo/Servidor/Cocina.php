<?php

namespace Tests\Costeo\Servidor;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Costeo\AdministrarInsumos;
use Pos\Application\Costeo\AdministrarRecetas;
use Pos\Application\Costeo\CompraRecibida;
use Pos\Application\Costeo\DatosDeInsumo;
use Pos\Application\Costeo\LineaComprada;
use Pos\Application\Costeo\RegistrarCompra;
use Pos\Application\Costeo\ResultadoDeCompra;
use Pos\Domain\Costeo\ComprobanteDeCompra;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\ModoDeDescarga;

final class Cocina
{
    public static function insumo(string $nombre, bool $esPreparacion = false, ?int $minimoMil = null): int
    {
        return app(AdministrarInsumos::class)->crear(new DatosDeInsumo(
            $nombre, 'kg', 'g', 1000, ModoDeDescarga::PorReceta, $esPreparacion, $minimoMil,
        ))->id;
    }

    public static function proveedor(): int
    {
        return self::fila('proveedor', ['razon_social' => 'Avícola San Juan']);
    }

    public static function comprar(int $localId, int $insumoId, int $cantidadMil, int $precioCent, int $igvCent = 0, ComprobanteDeCompra $comprobante = ComprobanteDeCompra::Boleta): ResultadoDeCompra
    {
        return app(RegistrarCompra::class)->recibir(new CompraRecibida(
            $localId, self::proveedor(), $comprobante, 'F001-1', [new LineaComprada($insumoId, $cantidadMil, $precioCent, $igvCent)],
        ));
    }

    public static function categoria(string $nombre): int
    {
        return self::fila('categoria', ['nombre' => $nombre]);
    }

    /** @param  list<Ingrediente>  $receta */
    public static function plato(string $nombre, int $categoriaId, array $receta = []): int
    {
        $id = self::fila('producto', ['categoria_id' => $categoriaId, 'nombre' => $nombre]);
        if ($receta !== []) {
            app(AdministrarRecetas::class)->guardarDePlato($id, $receta);
        }

        return $id;
    }

    /** @param  array<int, int>  $precios */
    public static function lista(array $precios, ?int $localId = null): int
    {
        $lista = DB::table('lista_precio')->where('local_id', $localId)->value('id') ?? self::fila('lista_precio', ['nombre' => 'Salón', 'local_id' => $localId]);
        foreach ($precios as $productoId => $precioCent) {
            self::fila('precio', ['lista_precio_id' => $lista, 'producto_id' => $productoId, 'precio_cent' => $precioCent, 'vigente_desde' => '2026-01-01']);
        }

        return $lista;
    }

    /** @param  array<string, mixed>  $detalle */
    public static function vender(int $localId, int $productoId, int $unidades, int $valorUnitCent, int $costoUnitMc, string $dia, array $detalle = [], string $estado = 'cobrada'): void
    {
        $ventaId = (string) Str::uuid();
        DB::table('venta')->insert([
            'id' => $ventaId, 'tenant_id' => Tenancy::actual(), 'dia_operativo' => $dia, 'local_id' => $localId,
            'dispositivo_id' => (string) Str::uuid(), 'canal' => 'salon', 'abierta_en' => "$dia 18:00+00", 'estado' => $estado,
        ]);
        DB::table('venta_detalle')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => Tenancy::actual(), 'venta_id' => $ventaId, 'dia_operativo' => $dia,
            'producto_id' => $productoId, 'nombre' => 'x', 'cantidad_mil' => $unidades * 1000, 'precio_unit_cent' => $valorUnitCent,
            'total_cent' => $unidades * $valorUnitCent, 'afectacion_igv' => '20', 'tasa_bp' => 0,
            'valor_venta_cent' => $unidades * $valorUnitCent, 'igv_cent' => 0, 'costo_unit_mc' => $costoUnitMc,
            'agregado_en' => "$dia 18:00+00", ...$detalle,
        ]);
    }

    /** @return array{int, int} */
    public static function saldo(int $insumoId): array
    {
        $fila = DB::table('insumo_stock')->where('tenant_id', Tenancy::actual())->where('insumo_id', $insumoId)->first();

        return [$fila->cantidad_mil ?? 0, $fila->costo_promedio_mc ?? 0];
    }

    /** @param  array<string, mixed>  $datos */
    private static function fila(string $tabla, array $datos): int
    {
        return DB::table($tabla)->insertGetId(['tenant_id' => Tenancy::actual(), ...$datos]);
    }
}
