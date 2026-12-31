<?php

namespace Pos\Api\Comercial;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\AdministrarPrecios;
use Pos\Application\Comercial\AdministrarCombos;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Comercial\ComponenteDeCombo;
use Pos\Infrastructure\Comercial\SustitutoDeCombo;

final class CombosController
{
    private const array TANDAS = ['entrada', 'fondo', 'postre', 'bebida'];

    public function listar(Request $peticion): JsonResponse
    {
        $categorias = Filtros::ids($peticion, 'categoria_id');
        $areas = Filtros::ids($peticion, 'area_preparacion_id');
        $locales = Filtros::ids($peticion, 'local_id');
        $estados = Filtros::opciones($peticion, 'estado', ['activo', 'archivado']);
        $disponible = Filtros::siONo($peticion, 'disponible');
        $sinPrecio = Filtros::siONo($peticion, 'sin_precio');
        $agotados = Agotado::query()->select('producto_id')->whereNull('hasta')->when($locales !== [], fn (Builder $marcas) => $marcas->whereIn('local_id', $locales));
        $conPrecio = Precio::query()->select('producto_id')->whereNull('anulado_en')->whereRaw('vigente_desde <= ?::timestamptz', [now()->toIso8601String()]);
        $consulta = Producto::query()->where('tipo', 'combo')
            ->when($categorias !== [], fn (Builder $combos) => $combos->whereIn('categoria_id', $categorias))
            ->when($areas !== [], fn (Builder $combos) => $combos->whereIn('area_preparacion_id', $areas))
            ->when(count($estados) === 1, fn (Builder $combos) => $combos->where('activo', $estados === ['activo']))
            ->when($disponible !== null, fn (Builder $combos) => $combos->whereIn('id', $agotados, 'and', $disponible === true))
            ->when($sinPrecio !== null, fn (Builder $combos) => $combos->whereIn('id', $conPrecio, 'and', $sinPrecio === true));
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'descripcion']);

        return Pagina::de($peticion, $consulta, new Orden('combos', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $combo): JsonResponse
    {
        $guardado = Producto::query()->where('tipo', 'combo')->findOrFail($combo);
        $componentes = ComponenteDeCombo::query()->where('combo_id', $combo)->whereNull('retirado_en')->orderBy('orden')->orderBy('id')->get();
        $sustitutos = SustitutoDeCombo::query()->whereIn('componente_id', $componentes->pluck('id'))->whereNull('retirado_en')->orderBy('producto_id')->get();
        $platos = Producto::query()->findMany([...$componentes->pluck('producto_id'), ...$sustitutos->pluck('producto_id')])->keyBy('id');
        $listas = ListaDePrecio::query()->pluck('nombre', 'id');

        return new JsonResponse([
            ...self::presentar($guardado),
            'componentes' => $componentes->map(fn (ComponenteDeCombo $componente): array => [
                'id' => $componente->id, 'producto_id' => $componente->producto_id, 'nombre' => $platos[$componente->producto_id]->nombre,
                'activo' => $platos[$componente->producto_id]->activo, 'area_preparacion_id' => $platos[$componente->producto_id]->getAttribute('area_preparacion_id'),
                'cantidad_mil' => $componente->cantidad_mil,
                'sustitutos' => $sustitutos->where('componente_id', $componente->id)->map(fn (SustitutoDeCombo $sustituto): array => [
                    'producto_id' => $sustituto->producto_id, 'nombre' => $platos[$sustituto->producto_id]->nombre,
                    'activo' => $platos[$sustituto->producto_id]->activo, 'recargo_cent' => $sustituto->recargo_cent,
                ])->values()->all(),
            ])->all(),
            'precios' => AdministrarPrecios::vigentesDe($combo)
                ->map(fn (Precio $precio): array => ['lista_precio_id' => $precio->lista_precio_id, 'lista' => $listas[$precio->lista_precio_id], 'precio_cent' => $precio->precio_cent])->all(),
        ]);
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'categoria_id' => ['required', 'integer:strict'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'area_preparacion_id' => ['nullable', 'integer:strict'],
            'tanda_sugerida' => ['nullable', Rule::in(self::TANDAS)],
        ]);

        return $this->ver(AdministrarCombos::crear($datos, self::componentes($peticion))->id)->setStatusCode(201);
    }

    public function editar(Request $peticion, int $combo): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'categoria_id' => ['sometimes', 'required', 'integer:strict'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'area_preparacion_id' => ['sometimes', 'nullable', 'integer:strict'],
            'tanda_sugerida' => ['sometimes', 'nullable', Rule::in(self::TANDAS)],
        ]);
        AdministrarCombos::exigir(Producto::query()->findOrFail($combo));
        AdministrarCarta::editarProducto($combo, $datos);

        return $this->ver($combo);
    }

    public function cambiar(Request $peticion, int $combo): JsonResponse
    {
        AdministrarCombos::cambiar($combo, self::componentes($peticion));

        return $this->ver($combo);
    }

    /** @return list<array{producto_id: int, cantidad_mil: int, sustitutos: list<array{producto_id: int, recargo_cent: int}>}> */
    private static function componentes(Request $peticion): array
    {
        $datos = $peticion->validate([
            'componentes' => ['required', 'list', 'min:1', 'max:20'],
            'componentes.*.producto_id' => ['required', 'integer:strict', 'distinct'],
            'componentes.*.cantidad' => ['required', 'integer:strict', 'min:1', 'max:50'],
            'componentes.*.sustitutos' => ['sometimes', 'list', 'max:20'],
            'componentes.*.sustitutos.*.producto_id' => ['required', 'integer:strict'],
            'componentes.*.sustitutos.*.recargo_cent' => ['required', 'integer:strict', 'min:0', 'max:10000000'],
        ]);

        return array_values(array_map(fn (array $componente): array => [
            'producto_id' => $componente['producto_id'], 'cantidad_mil' => $componente['cantidad'] * 1000, 'sustitutos' => array_values($componente['sustitutos'] ?? []),
        ], $datos['componentes']));
    }

    /** @return array<string, mixed> */
    private static function presentar(Producto $producto): array
    {
        return $producto->makeHidden('tenant_id')->attributesToArray();
    }
}
