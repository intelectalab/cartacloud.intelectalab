<?php

namespace Pos\Application\Comercial;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\AdministrarPrecios;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Producto;

final class ImportarCarta
{
    /** @return array{platos: int, categorias: int, grupos: int} */
    public static function guardar(string $contenido): array
    {
        return DB::transaction(function () use ($contenido): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['carta.importar', Tenancy::actual() & 0x7FFFFFFF]);
            $carta = RevisarCarta::leer($contenido);
            if ($carta->errores !== []) {
                throw ErrorComercial::CartaConErrores->problema();
            }
            foreach ($carta->grupos as $grupo) {
                AdministrarCarta::crearGrupo(
                    ['nombre' => $grupo['nombre'], 'minimo' => $grupo['minimo'], 'maximo' => $grupo['maximo']],
                    array_map(fn (array $opcion): array => ['nombre' => $opcion['nombre'], 'precio_cent' => $opcion['precio_cent']], $grupo['opciones']),
                );
            }
            $orden = (int) Categoria::query()->max('orden');
            foreach ($carta->categoriasNuevas as $nombre) {
                Maestros::crear(new Categoria(['nombre' => $nombre, 'orden' => ++$orden]));
            }
            $lista = self::listaGeneral();
            self::guardarPlatos($carta->platos, $lista->id);
            $guardado = ['platos' => count($carta->platos), 'categorias' => count($carta->categoriasNuevas), 'grupos' => count($carta->grupos)];
            Maestros::anotar(AccionComercial::ImportarCarta, $lista, $guardado);

            return $guardado;
        });
    }

    /** @param  list<array{fila: int, categoria: string, nombre: string, variante_de: string|null, descripcion: string|null, precio_cent: int, afectacion_igv: string, area_id: int|null, tanda: string|null, grupos: list<string>}>  $platos */
    private static function guardarPlatos(array $platos, int $listaId): void
    {
        $categorias = self::ids(Categoria::query()->where('activa', true)->pluck('id', 'nombre')->all());
        $grupos = self::ids(GrupoDeModificadores::query()->where('activo', true)->pluck('id', 'nombre')->all());
        $principales = self::ids(Producto::query()->where('activo', true)->whereNull('variante_de_id')->pluck('id', 'nombre')->all());
        usort($platos, fn (array $uno, array $otro): int => [$uno['variante_de'] !== null, $uno['fila']] <=> [$otro['variante_de'] !== null, $otro['fila']]);
        foreach ($platos as $plato) {
            $guardado = AdministrarCarta::crearProducto([
                'nombre' => $plato['nombre'],
                'categoria_id' => $categorias[RevisarCarta::clave($plato['categoria'])],
                'variante_de_id' => $plato['variante_de'] === null ? null : $principales[RevisarCarta::clave($plato['variante_de'])],
                'descripcion' => $plato['descripcion'],
                'afectacion_igv' => $plato['afectacion_igv'],
                'area_preparacion_id' => $plato['area_id'],
                'tanda_sugerida' => $plato['tanda'],
            ]);
            if ($plato['variante_de'] === null) {
                $principales[RevisarCarta::clave($plato['nombre'])] = $guardado->id;
            }
            AdministrarPrecios::crear($listaId, $guardado->id, $plato['precio_cent'], null);
            if ($plato['grupos'] !== []) {
                AdministrarCarta::elegirGrupos($guardado->id, array_map(fn (string $grupo): int => $grupos[$grupo], $plato['grupos']));
            }
        }
    }

    private static function listaGeneral(): ListaDePrecio
    {
        return ListaDePrecio::query()->whereNull('local_id')->whereNull('canal')->first()
            ?? AdministrarPrecios::crearLista(['nombre' => 'Carta general', 'local_id' => null, 'canal' => null]);
    }

    /**
     * @param  array<string, int>  $porNombre
     * @return array<string, int>
     */
    private static function ids(array $porNombre): array
    {
        $ids = [];
        foreach ($porNombre as $nombre => $id) {
            $ids[RevisarCarta::clave((string) $nombre)] = $id;
        }

        return $ids;
    }
}
