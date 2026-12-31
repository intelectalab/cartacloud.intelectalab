<?php

namespace Pos\Infrastructure\Canales;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\RecetaVigente;
use Pos\Domain\Precios\EleccionDePrecio;
use Pos\Domain\Precios\PrecioDeLista;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\GrupoDeProducto;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class CartaPublicada
{
    public function __construct(private RecetasGuardadas $recetas) {}

    /** @return list<array{id: int, nombre: string}> */
    public function categorias(): array
    {
        return array_values(Categoria::query()->where('activa', true)->orderBy('orden')->orderBy('id')->get()
            ->map(fn (Categoria $una): array => ['id' => $una->id, 'nombre' => $una->nombre])->all());
    }

    /**
     * @param  list<string>  $canales
     * @return array<int, array{id: int, categoria_id: int, variante_de_id: int|null, nombre: string, descripcion: string|null, foto_url: string|null, precio_cent: int|null, afectacion_igv: string, aplica_icbper: bool, grupos: list<array{id: int, nombre: string, minimo: int, maximo: int, opciones: list<array{id: int, nombre: string, precio_cent: int}>}>}>
     */
    public function platos(int $localId, array $canales): array
    {
        $precios = self::precios($localId, $canales);
        $grupos = self::grupos();
        $agotados = array_flip(Agotado::query()->where('local_id', $localId)->whereNull('hasta')->pluck('producto_id')->all());
        $productos = Producto::query()->where('activo', true)->where('tipo', 'simple')->orderBy('nombre')->orderBy('id')
            ->whereIn('categoria_id', Categoria::query()->select('id')->where('activa', true))->get();
        $platos = [];
        foreach ($productos as $producto) {
            $susGrupos = $grupos[$producto->id] ?? [];
            if (isset($agotados[$producto->id]) || isset($agotados[$producto->variante_de_id ?? 0]) || ! self::sePuedeElegir($susGrupos)) {
                continue;
            }
            $platos[$producto->id] = [
                'id' => $producto->id,
                'categoria_id' => $producto->categoria_id,
                'variante_de_id' => $producto->variante_de_id,
                'nombre' => $producto->nombre,
                'descripcion' => $producto->getAttribute('descripcion'),
                'foto_url' => $producto->getAttribute('foto_url'),
                'precio_cent' => $precios[$producto->id] ?? null,
                'afectacion_igv' => (string) $producto->getAttribute('afectacion_igv'),
                'aplica_icbper' => (bool) $producto->getAttribute('aplica_icbper'),
                'grupos' => $susGrupos,
            ];
        }
        $conVariantes = array_flip(array_filter(array_column(array_filter($platos, fn (array $plato): bool => $plato['precio_cent'] !== null), 'variante_de_id')));

        return array_filter($platos, fn (array $plato): bool => $plato['precio_cent'] !== null || isset($conVariantes[$plato['id']]));
    }

    /** @return array<int, list<string>> */
    public function alergenos(): array
    {
        $deInsumo = [];
        foreach (DB::table('insumo_alergeno')->join('alergeno', 'alergeno.id', '=', 'insumo_alergeno.alergeno_id')
            ->where('insumo_alergeno.tenant_id', Tenancy::actual())->where('insumo_alergeno.activo', true)->orderBy('alergeno.nombre')
            ->get(['insumo_alergeno.insumo_id', 'alergeno.nombre']) as $fila) {
            $deInsumo[(int) $fila->insumo_id][] = (string) $fila->nombre;
        }
        $preparaciones = $this->recetas->dePreparaciones();
        $dePlato = [];
        foreach ($this->recetas->dePlatos() as $productoId => $receta) {
            $nombres = array_merge([], ...array_map(fn (int $insumo): array => $deInsumo[$insumo] ?? [], self::insumos($receta, $preparaciones)));
            $nombres = array_values(array_unique($nombres));
            sort($nombres);
            $dePlato[$productoId] = $nombres;
        }

        return $dePlato;
    }

    /**
     * @param  array<int, RecetaVigente>  $preparaciones
     * @param  array<int, true>  $vistos
     * @return list<int>
     */
    private static function insumos(RecetaVigente $receta, array $preparaciones, array $vistos = []): array
    {
        $insumos = [];
        foreach ($receta->ingredientes as $ingrediente) {
            $id = $ingrediente->insumoId;
            if (isset($vistos[$id])) {
                continue;
            }
            $insumos[] = $id;
            if (isset($preparaciones[$id])) {
                $insumos = [...$insumos, ...self::insumos($preparaciones[$id], $preparaciones, $vistos + [$id => true])];
            }
        }

        return $insumos;
    }

    /**
     * @param  list<string>  $canales
     * @return array<int, int>
     */
    private static function precios(int $localId, array $canales): array
    {
        $listas = ListaDePrecio::query()->get()->keyBy('id');
        $vigentes = Precio::query()->selectRaw('distinct on (lista_precio_id, producto_id) precio.*')->whereNull('anulado_en')
            ->whereRaw('vigente_desde <= now()')->orderBy('lista_precio_id')->orderBy('producto_id')->orderByDesc('vigente_desde')->get()->groupBy('producto_id');

        return $vigentes->map(fn (Collection $delPlato): ?int => self::elegir($localId, $canales, array_values($delPlato->map(
            fn (Precio $precio): PrecioDeLista => new PrecioDeLista(
                $precio->lista_precio_id, $listas[$precio->lista_precio_id]->local_id, $listas[$precio->lista_precio_id]->canal, $precio->precio_cent,
            ),
        )->all())))->reject(fn (?int $precio): bool => $precio === null)->all();
    }

    /**
     * @param  list<string>  $canales
     * @param  list<PrecioDeLista>  $vigentes
     */
    private static function elegir(int $localId, array $canales, array $vigentes): ?int
    {
        $general = null;
        foreach ($canales as $canal) {
            $elegido = EleccionDePrecio::para($localId, $canal, $vigentes);
            if ($elegido?->canal !== null) {
                return $elegido->precioCent;
            }
            $general ??= $elegido;
        }

        return $general?->precioCent;
    }

    /** @return array<int, list<array{id: int, nombre: string, minimo: int, maximo: int, opciones: list<array{id: int, nombre: string, precio_cent: int}>}>> */
    private static function grupos(): array
    {
        $grupos = GrupoDeModificadores::query()->where('activo', true)->with('modificadores')->get()->keyBy('id');
        $dePlato = [];
        foreach (GrupoDeProducto::query()->where('activo', true)->orderBy('orden')->orderBy('grupo_id')->get() as $enlace) {
            $grupo = $grupos[$enlace->grupo_id] ?? null;
            if ($grupo === null) {
                continue;
            }
            $dePlato[$enlace->producto_id][] = [
                'id' => $grupo->id, 'nombre' => $grupo->nombre, 'minimo' => $grupo->minimo, 'maximo' => $grupo->maximo,
                'opciones' => array_values($grupo->modificadores->where('activo', true)->map(
                    fn (Modificador $una): array => ['id' => $una->id, 'nombre' => $una->nombre, 'precio_cent' => $una->precio_cent],
                )->all()),
            ];
        }

        return $dePlato;
    }

    /** @param  list<array{id: int, nombre: string, minimo: int, maximo: int, opciones: list<array{id: int, nombre: string, precio_cent: int}>}>  $grupos */
    private static function sePuedeElegir(array $grupos): bool
    {
        return array_all($grupos, fn (array $grupo): bool => count($grupo['opciones']) >= $grupo['minimo']);
    }
}
