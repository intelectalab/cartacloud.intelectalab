<?php

namespace Pos\Infrastructure\Cadena;

use Illuminate\Database\Eloquent\Collection;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\GrupoDeProducto;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;

final class CartaPropia
{
    public const array DATOS_DEL_PLATO = ['nombre', 'descripcion', 'codigo_sunat', 'afectacion_igv', 'tanda_sugerida', 'foto_url', 'aplica_icbper'];

    /** @return array{categorias: list<array<string, mixed>>, grupos: list<array<string, mixed>>, productos: list<array<string, mixed>>} */
    public static function leer(): array
    {
        $categorias = Categoria::query()->where('activa', true)->orderBy('orden')->orderBy('id')->get();
        $productos = Producto::query()->where('activo', true)->where('tipo', 'simple')->whereIn('categoria_id', $categorias->modelKeys())->orderBy('id')->get();
        $grupos = GrupoDeModificadores::query()->where('activo', true)->with('modificadores')->orderBy('id')->get();
        $delPlato = self::gruposPorPlato(array_values($productos->modelKeys()), array_values($grupos->modelKeys()));
        $precios = self::preciosGenerales(array_values($productos->modelKeys()));

        return [
            'categorias' => array_values($categorias->map(fn (Categoria $una): array => $una->only(['id', 'nombre', 'orden']))->all()),
            'grupos' => array_values($grupos->map(fn (GrupoDeModificadores $grupo): array => [
                ...$grupo->only(['id', 'nombre', 'minimo', 'maximo']),
                'opciones' => array_values($grupo->modificadores->where('activo', true)->map(fn (Modificador $una): array => $una->only(['id', 'nombre', 'precio_cent']))->all()),
            ])->all()),
            'productos' => array_values($productos->map(fn (Producto $producto): array => [
                ...$producto->only(['id', 'categoria_id', ...self::DATOS_DEL_PLATO]),
                'variante_de_id' => $productos->contains('id', $producto->variante_de_id) ? $producto->variante_de_id : null,
                'precio_cent' => $precios[$producto->id] ?? null,
                'grupos' => $delPlato[$producto->id] ?? [],
            ])->all()),
        ];
    }

    public static function listaGeneral(): ?ListaDePrecio
    {
        return ListaDePrecio::query()->whereNull('local_id')->whereNull('canal')->first();
    }

    /**
     * @param  list<int>  $productoIds
     * @return array<int, int>
     */
    public static function preciosGenerales(array $productoIds): array
    {
        $lista = self::listaGeneral();
        if ($lista === null) {
            return [];
        }

        return Precio::query()->selectRaw('distinct on (producto_id) producto_id, precio_cent')->where('lista_precio_id', $lista->id)
            ->whereIn('producto_id', $productoIds)->whereNull('anulado_en')->whereRaw('vigente_desde <= clock_timestamp()')
            ->orderBy('producto_id')->orderByDesc('vigente_desde')->pluck('precio_cent', 'producto_id')->all();
    }

    /**
     * @param  list<int>  $productoIds
     * @param  list<int>  $grupoIds
     * @return array<int, list<int>>
     */
    public static function gruposPorPlato(array $productoIds, array $grupoIds): array
    {
        return GrupoDeProducto::query()->whereIn('producto_id', $productoIds)->whereIn('grupo_id', $grupoIds)->where('activo', true)
            ->orderBy('orden')->orderBy('grupo_id')->get()->groupBy('producto_id')
            ->map(fn (Collection $suyos): array => array_values($suyos->pluck('grupo_id')->all()))->all();
    }
}
