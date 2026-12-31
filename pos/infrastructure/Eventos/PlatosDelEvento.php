<?php

namespace Pos\Infrastructure\Eventos;

use Pos\Domain\Costeo\LibroDeCostos;
use Pos\Domain\Precios\EleccionDePrecio;
use Pos\Domain\Precios\PrecioDeLista;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Costeo\Almacen;
use Pos\Infrastructure\Costeo\RecetasGuardadas;
use Pos\Infrastructure\Costeo\Saldo;

final readonly class PlatosDelEvento
{
    private const string CANAL = 'evento';

    public function __construct(private RecetasGuardadas $recetas) {}

    /** @return array<int, array{version: int, costo_mc: int|null}> */
    public function costos(int $localId): array
    {
        $promedios = Saldo::query()->whereIn('almacen_id', Almacen::query()->select('id')->where('local_id', $localId))
            ->pluck('costo_promedio_mc', 'insumo_id')->all();
        $libro = new LibroDeCostos($promedios, $this->recetas->dePreparaciones());
        $costos = [];
        foreach ($this->recetas->dePlatos() as $productoId => $receta) {
            $costeado = $libro->costear($receta);
            $costos[$productoId] = ['version' => $receta->versionId, 'costo_mc' => $costeado->sinCosto === [] ? $costeado->receta->costoMc : null];
        }

        return $costos;
    }

    /** @return list<array{producto_id: int, nombre: string, precio_cent: int|null, costo_unit_mc: int|null}> */
    public function listar(int $localId): array
    {
        $costos = $this->costos($localId);
        $listas = ListaDePrecio::query()->get()->keyBy('id');
        $precios = Precio::query()->selectRaw('distinct on (lista_precio_id, producto_id) precio.*')->whereNull('anulado_en')
            ->whereRaw('vigente_desde <= now()')->orderBy('lista_precio_id')->orderBy('producto_id')->orderByDesc('vigente_desde')->get()
            ->groupBy('producto_id');

        return array_values(Producto::query()->where('activo', true)->orderBy('nombre')->orderBy('id')->get()
            ->map(function (Producto $plato) use ($localId, $costos, $listas, $precios): array {
                $vigentes = ($precios[$plato->id] ?? collect())->map(fn (Precio $precio): PrecioDeLista => new PrecioDeLista(
                    $precio->lista_precio_id,
                    $listas[$precio->lista_precio_id]->local_id,
                    $listas[$precio->lista_precio_id]->canal,
                    $precio->precio_cent,
                ));

                return [
                    'producto_id' => $plato->id,
                    'nombre' => $plato->nombre,
                    'precio_cent' => EleccionDePrecio::para($localId, self::CANAL, array_values($vigentes->all()))?->precioCent,
                    'costo_unit_mc' => $costos[$plato->id]['costo_mc'] ?? null,
                ];
            })->all());
    }
}
