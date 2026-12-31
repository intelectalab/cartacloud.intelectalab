<?php

namespace Pos\Api\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Periodo;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\MenuClasificado;
use Pos\Domain\Costeo\PlatoClasificado;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\CartaConCostos;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\ListasDelLocal;
use Pos\Infrastructure\Costeo\MenuDelPeriodo;
use Pos\Infrastructure\Costeo\Plato;
use Pos\Infrastructure\Costeo\PlatoDeCarta;

final readonly class MargenController
{
    public function __construct(
        private CartaConCostos $carta,
        private ListasDelLocal $listas,
        private MenuDelPeriodo $menu,
    ) {}

    public function carta(Request $peticion): JsonResponse
    {
        $peticion->validate(['lista_precio_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/']]);
        $localId = $peticion->integer('local_id');
        $listas = $this->listas->para($localId);
        $elegida = $peticion->filled('lista_precio_id')
            ? array_find($listas, fn (ListaDePrecio $lista): bool => $lista->id === $peticion->integer('lista_precio_id')) ?? throw Problema::de(CodigoDeError::RelacionInvalida)
            : $listas[0] ?? null;
        $platos = $elegida === null ? [] : $this->carta->listar($localId, $elegida->id, Calendario::hoy());
        $categorias = Categoria::query()->pluck('nombre', 'id');
        $insumos = Insumo::query()->whereIn('id', array_merge(...array_map(fn (PlatoDeCarta $plato): array => $plato->sinCosto, $platos)))->pluck('nombre', 'id');

        return new JsonResponse([
            'lista_precio_id' => $elegida?->id,
            'listas' => array_map(fn (ListaDePrecio $lista): array => ['id' => $lista->id, 'nombre' => $lista->nombre], $listas),
            'platos' => array_map(fn (PlatoDeCarta $plato): array => [
                'producto_id' => $plato->productoId,
                'nombre' => $plato->nombre,
                'categoria' => $categorias[$plato->categoriaId] ?? null,
                'precio_cent' => $plato->precioCent,
                'valor_venta_cent' => $plato->valorVentaCent,
                'con_receta' => $plato->versionDeRecetaId !== null,
                'costo_cent' => $plato->margen === null ? null : Costo::enCentimos((int) $plato->costoMc),
                'contribucion_cent' => $plato->margen?->contribucionCent,
                'margen_bp' => $plato->margen?->margenBp,
                'sin_costo' => array_map(fn (int $id): ?string => $insumos[$id] ?? null, $plato->sinCosto),
            ], $platos),
        ]);
    }

    public function menu(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'categoria_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'factor_popularidad_bp' => ['nullable', 'regex:/^[1-9][0-9]{0,4}$/'],
        ]);
        $periodo = Periodo::de($peticion);
        $pedido = [
            $peticion->integer('local_id'), $periodo->desde, $periodo->hasta,
            $peticion->filled('factor_popularidad_bp') ? $peticion->integer('factor_popularidad_bp') : null,
        ];
        $porCategoria = $this->menu->porCategoria(...$pedido);
        $menu = $peticion->filled('categoria_id')
            ? $porCategoria[$peticion->integer('categoria_id')] ?? new MenuClasificado([], null, null)
            : $this->menu->deTodaLaCarta(...$pedido);
        $nombres = Plato::query()->whereIn('id', array_map(fn (PlatoClasificado $plato): int => $plato->productoId, $menu->platos))->pluck('nombre', 'id');

        return new JsonResponse([
            'categorias' => Categoria::query()->whereIn('id', array_keys($porCategoria))->orderBy('orden')->orderBy('nombre')->get()
                ->map(fn (Categoria $categoria): array => ['id' => $categoria->id, 'nombre' => $categoria->nombre])->all(),
            'umbral_unidades_mil' => $menu->popularidadMinimaMil,
            'umbral_contribucion_cent' => $menu->contribucionMediaCent,
            'platos' => array_map(fn (PlatoClasificado $plato): array => [
                'producto_id' => $plato->productoId,
                'nombre' => $nombres[$plato->productoId] ?? null,
                'unidades_mil' => $plato->unidadesMil,
                'contribucion_unit_cent' => $plato->contribucionUnitCent,
                'contribucion_total_cent' => $plato->contribucionTotalCent,
                'cuadrante' => $plato->cuadrante?->value,
            ], $menu->porContribucionUnitaria()),
        ]);
    }
}
