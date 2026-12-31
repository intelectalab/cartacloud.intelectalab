<?php

namespace Pos\Application\Cadena;

use Core\Audit\Bitacora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Rol;

final class CopiarLocal
{
    private const array AJUSTES = [
        'tipo', 'hora_corte', 'recargo_consumo_bp', 'recargo_texto', 'modo_mostrador', 'meta_laboral_bp', 'meta_insumos_bp',
        'factor_popularidad_bp', 'horas_sin_subir', 'confirma_mozo',
    ];

    /** @return array<string, mixed> */
    public static function previa(int $origenId): array
    {
        $origen = Local::query()->findOrFail($origenId);

        return [
            'local' => $origen->nombre,
            'areas' => self::areas($origenId)->pluck('nombre')->all(),
            'listas' => self::listas($origenId)->map(fn (ListaDePrecio $lista): array => [
                'nombre' => $lista->nombre, 'canal' => $lista->canal, 'precios' => self::precios($lista->id)->count(),
            ])->all(),
            'categorias' => Categoria::query()->where('activa', true)->count(),
            'platos' => Producto::query()->where('activo', true)->count(),
            'roles' => Rol::query()->whereNull('archivado_en')->orderBy('id')->pluck('nombre')->all(),
            'ajustes' => [...$origen->only(self::AJUSTES), 'hora_corte' => substr($origen->hora_corte, 0, 5)],
        ];
    }

    /** @param  array<string, mixed>  $datos */
    public static function copiar(int $origenId, array $datos): Local
    {
        return DB::transaction(function () use ($origenId, $datos): Local {
            $origen = Local::query()->sharedLock()->findOrFail($origenId);
            $nuevo = Local::query()->create([...$origen->only(self::AJUSTES), ...$datos, 'clonado_de_local_id' => $origenId]);
            $areas = self::areas($origenId);
            foreach ($areas as $area) {
                Area::query()->create([
                    ...$area->only(['nombre', 'umbral_alerta_seg', 'umbral_critico_seg', 'usa_pantalla']), 'local_id' => $nuevo->id, 'copiada_de_id' => $area->id,
                ]);
            }
            $precios = 0;
            $listas = self::listas($origenId);
            foreach ($listas as $lista) {
                $copia = ListaDePrecio::query()->create([...$lista->only(['nombre', 'canal']), 'local_id' => $nuevo->id]);
                foreach (self::precios($lista->id)->get() as $precio) {
                    Precio::query()->create([
                        'lista_precio_id' => $copia->id, 'producto_id' => $precio->producto_id, 'precio_cent' => $precio->precio_cent,
                        'vigente_desde' => $precio->getRawOriginal('vigente_desde'),
                    ]);
                    $precios++;
                }
            }
            Bitacora::registrar(AccionDeCadena::CopiarLocal, 'local', $nuevo->id, [
                'nombre' => $nuevo->nombre, 'copiado_de' => $origenId, 'areas' => $areas->count(), 'listas' => $listas->count(), 'precios' => $precios,
            ], $nuevo->id);

            return $nuevo->refresh();
        });
    }

    /** @return Collection<int, Area> */
    private static function areas(int $localId): Collection
    {
        return Area::query()->where('local_id', $localId)->where('activa', true)->orderBy('id')->get();
    }

    /** @return Collection<int, ListaDePrecio> */
    private static function listas(int $localId): Collection
    {
        return ListaDePrecio::query()->where('local_id', $localId)->orderBy('id')->get();
    }

    /** @return Builder<Precio> */
    private static function precios(int $listaId): Builder
    {
        return Precio::query()->where('lista_precio_id', $listaId)->whereNull('anulado_en')
            ->whereIn('producto_id', Producto::query()->select('id')->where('activo', true))
            ->whereNotExists(fn ($posterior) => $posterior->from('precio as posterior')
                ->whereColumn('posterior.tenant_id', 'precio.tenant_id')->whereColumn('posterior.lista_precio_id', 'precio.lista_precio_id')
                ->whereColumn('posterior.producto_id', 'precio.producto_id')->whereNull('posterior.anulado_en')
                ->whereRaw('posterior.vigente_desde <= now()')->whereColumn('posterior.vigente_desde', '>', 'precio.vigente_desde'));
    }
}
