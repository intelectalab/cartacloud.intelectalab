<?php

namespace Pos\Api\Carta;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\AdministrarPrecios;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\GrupoDeProducto;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;

final class ProductosController
{
    private const array AFECTACIONES = ['10', '20', '30'];

    private const array TANDAS = ['entrada', 'fondo', 'postre', 'bebida'];

    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Producto::query()
            ->when($peticion->filled('categoria_id'), fn ($productos) => $productos->where('categoria_id', $peticion->integer('categoria_id')))
            ->when($peticion->filled('tipo'), fn ($productos) => $productos->where('tipo', $peticion->string('tipo')->value()));
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'descripcion']);

        return Pagina::de($peticion, $consulta, new Orden('productos', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $producto): JsonResponse
    {
        $guardado = Producto::query()->findOrFail($producto);
        $usados = GrupoDeProducto::query()->where('producto_id', $producto)->where('activo', true)->orderBy('orden')->pluck('grupo_id');
        $grupos = GrupoDeModificadores::query()->findMany($usados)->sortBy(fn (GrupoDeModificadores $grupo) => $usados->search($grupo->id));
        $listas = ListaDePrecio::query()->pluck('nombre', 'id');

        return new JsonResponse([
            ...self::presentar($guardado),
            'variantes' => Producto::query()->where('variante_de_id', $producto)->orderBy('id')->get()
                ->map(fn (Producto $variante): array => ['id' => $variante->id, 'nombre' => $variante->nombre, 'activo' => $variante->activo])->all(),
            'grupos' => $grupos->map(fn (GrupoDeModificadores $grupo): array => ['id' => $grupo->id, 'nombre' => $grupo->nombre, 'minimo' => $grupo->minimo, 'maximo' => $grupo->maximo])->values()->all(),
            'precios' => AdministrarPrecios::vigentesDe($producto)
                ->map(fn (Precio $precio): array => ['lista_precio_id' => $precio->lista_precio_id, 'lista' => $listas[$precio->lista_precio_id], 'precio_cent' => $precio->precio_cent])->all(),
        ]);
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'categoria_id' => ['required', 'integer:strict'],
            'variante_de_id' => ['nullable', 'integer:strict'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'codigo_sunat' => ['nullable', 'string', 'max:20'],
            'afectacion_igv' => ['sometimes', 'required', Rule::in(self::AFECTACIONES)],
            'area_preparacion_id' => ['nullable', 'integer:strict'],
            'tanda_sugerida' => ['nullable', Rule::in(self::TANDAS)],
            'aplica_icbper' => ['sometimes', 'required', 'boolean'],
        ]);

        return $this->ver(AdministrarCarta::crearProducto($datos)->id)->setStatusCode(201);
    }

    public function editar(Request $peticion, int $producto): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'categoria_id' => ['sometimes', 'required', 'integer:strict'],
            'variante_de_id' => ['sometimes', 'nullable', 'integer:strict'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'codigo_sunat' => ['sometimes', 'nullable', 'string', 'max:20'],
            'afectacion_igv' => ['sometimes', 'required', Rule::in(self::AFECTACIONES)],
            'area_preparacion_id' => ['sometimes', 'nullable', 'integer:strict'],
            'tanda_sugerida' => ['sometimes', 'nullable', Rule::in(self::TANDAS)],
            'aplica_icbper' => ['sometimes', 'required', 'boolean'],
        ]);
        AdministrarCarta::editarProducto($producto, $datos);

        return $this->ver($producto);
    }

    public function elegirGrupos(Request $peticion, int $producto): JsonResponse
    {
        $peticion->validate(['grupos' => ['present', 'array', 'max:20'], 'grupos.*' => ['required', 'integer:strict', 'distinct']]);
        AdministrarCarta::elegirGrupos($producto, array_values(array_filter($peticion->array('grupos'), is_int(...))));

        return $this->ver($producto);
    }

    public function archivar(Request $peticion, int $producto): Response
    {
        AdministrarCarta::archivarProducto($producto, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $producto): Response
    {
        AdministrarCarta::reactivarProducto($producto);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Producto $producto): array
    {
        return $producto->makeHidden('tenant_id')->attributesToArray();
    }
}
