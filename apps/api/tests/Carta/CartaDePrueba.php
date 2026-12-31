<?php

namespace Tests\Carta;

use Core\Auth\Tenancy\Tenancy;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\GrupoDeProducto;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;
use Tests\Aislamiento\EmpresaDePrueba;

final class CartaDePrueba
{
    /** @return array<string, int> */
    public static function crear(EmpresaDePrueba $empresa): array
    {
        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa): array {
            $categoria = Categoria::query()->create(['nombre' => 'Fondos'])->id;
            $area = Area::query()->create(['local_id' => $empresa->localId, 'nombre' => 'Parrilla'])->id;
            $producto = Producto::query()->create(['nombre' => 'Lomo saltado', 'categoria_id' => $categoria, 'area_preparacion_id' => $area])->id;
            $grupo = GrupoDeModificadores::query()->create(['nombre' => 'Término', 'minimo' => 1, 'maximo' => 1])->id;
            Modificador::query()->create(['grupo_id' => $grupo, 'nombre' => 'A punto']);
            GrupoDeProducto::query()->create(['producto_id' => $producto, 'grupo_id' => $grupo]);
            $lista = ListaDePrecio::query()->create(['nombre' => 'Salón', 'canal' => 'salon'])->id;
            Precio::query()->create(['lista_precio_id' => $lista, 'producto_id' => $producto, 'precio_cent' => 3500, 'vigente_desde' => '2026-01-01 00:00:00+00']);
            Agotado::query()->create(['local_id' => $empresa->localId, 'producto_id' => $producto]);

            return ['categoriaId' => $categoria, 'areaId' => $area, 'productoId' => $producto, 'grupoId' => $grupo, 'listaId' => $lista];
        });
    }
}
