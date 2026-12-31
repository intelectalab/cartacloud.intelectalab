<?php

namespace Pos\Application\Carta;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Pos\Application\Comercial\AdministrarCombos;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\GrupoDeProducto;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Producto;

final class AdministrarCarta
{
    public static function archivarCategoria(int $id, string $motivo): void
    {
        Maestros::archivar(Categoria::class, $id, $motivo, 'activa', fn () => self::exigirSinUso('categoria_id', $id, ErrorDeCarta::CategoriaEnUso));
    }

    public static function archivarArea(int $id, string $motivo): void
    {
        Maestros::archivar(Area::class, $id, $motivo, 'activa', fn () => self::exigirSinUso('area_preparacion_id', $id, ErrorDeCarta::AreaEnUso));
    }

    /** @param  array<string, mixed>  $datos */
    public static function crearProducto(array $datos): Producto
    {
        return Maestros::crear(new Producto($datos), self::comprobarProducto(...));
    }

    /** @param  array<string, mixed>  $datos */
    public static function editarProducto(int $id, array $datos): Producto
    {
        return Maestros::editar(Producto::class, $id, $datos, self::comprobarProducto(...));
    }

    public static function archivarProducto(int $id, string $motivo): void
    {
        Maestros::archivar(Producto::class, $id, $motivo, 'activo', function () use ($id): void {
            self::exigirSinUso('variante_de_id', $id, ErrorDeCarta::TieneVariantes);
            if (AdministrarCombos::usan($id)) {
                throw ErrorDeCarta::EstaEnCombo->problema();
            }
        });
    }

    public static function reactivarProducto(int $id): void
    {
        Maestros::reactivar(Producto::class, $id, 'activo', self::comprobarProducto(...));
    }

    /** @param  list<int>  $grupos */
    public static function elegirGrupos(int $productoId, array $grupos): void
    {
        DB::transaction(function () use ($productoId, $grupos): void {
            $producto = Producto::query()->lockForUpdate()->findOrFail($productoId);
            foreach ($grupos as $grupoId) {
                self::activo(GrupoDeModificadores::class, $grupoId, 'activo');
            }
            GrupoDeProducto::query()->where('producto_id', $productoId)->whereNotIn('grupo_id', $grupos)->update(['activo' => false]);
            foreach ($grupos as $orden => $grupoId) {
                $guardado = GrupoDeProducto::query()->where('producto_id', $productoId)->where('grupo_id', $grupoId);
                if ($guardado->clone()->doesntExist()) {
                    GrupoDeProducto::query()->create(['producto_id' => $productoId, 'grupo_id' => $grupoId, 'orden' => $orden]);
                }
                $guardado->update(['orden' => $orden, 'activo' => true]);
            }
            Maestros::anotar(AccionDeCarta::CambiarModificadores, $producto, ['grupos' => $grupos]);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<array<string, mixed>>  $opciones
     */
    public static function crearGrupo(array $datos, array $opciones): GrupoDeModificadores
    {
        return DB::transaction(function () use ($datos, $opciones): GrupoDeModificadores {
            $grupo = Maestros::crear(new GrupoDeModificadores($datos), fn (GrupoDeModificadores $nuevo) => self::comprobarLimites($nuevo, count($opciones)));
            foreach ($opciones as $opcion) {
                Maestros::crear(new Modificador([...$opcion, 'grupo_id' => $grupo->id]));
            }

            return $grupo;
        });
    }

    /** @param  array<string, mixed>  $datos */
    public static function editarGrupo(int $id, array $datos): GrupoDeModificadores
    {
        return Maestros::editar(GrupoDeModificadores::class, $id, $datos, fn (GrupoDeModificadores $grupo) => self::comprobarLimites($grupo, self::opcionesActivas($id)));
    }

    public static function archivarGrupo(int $id, string $motivo): void
    {
        Maestros::archivar(GrupoDeModificadores::class, $id, $motivo, 'activo', function () use ($id): void {
            $productos = GrupoDeProducto::query()->select('producto_id')->where('grupo_id', $id)->where('activo', true);
            if (Producto::query()->whereIn('id', $productos)->where('activo', true)->exists()) {
                throw ErrorDeCarta::GrupoEnUso->problema();
            }
        });
    }

    /** @param  array<string, mixed>  $datos */
    public static function crearOpcion(int $grupoId, array $datos): Modificador
    {
        return DB::transaction(function () use ($grupoId, $datos): Modificador {
            GrupoDeModificadores::query()->lockForUpdate()->findOrFail($grupoId);

            return Maestros::crear(new Modificador([...$datos, 'grupo_id' => $grupoId]));
        });
    }

    public static function archivarOpcion(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $grupo = GrupoDeModificadores::query()->lockForUpdate()->findOrFail(Modificador::query()->findOrFail($id)->grupo_id);
            Maestros::archivar(Modificador::class, $id, $motivo, 'activo', function () use ($grupo): void {
                if (self::opcionesActivas($grupo->id) - 1 < max(1, $grupo->minimo)) {
                    throw ErrorDeCarta::FaltanOpciones->problema();
                }
            });
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $clase
     * @return TModel
     */
    public static function activo(string $clase, int $id, string $columna): Model
    {
        $registro = $clase::query()->whereKey($id)->sharedLock()->first() ?? throw Problema::de(CodigoDeError::RelacionInvalida);
        if ($registro->getAttribute($columna) !== true) {
            throw ErrorDeCarta::EstaArchivado->problema();
        }

        return $registro;
    }

    private static function comprobarProducto(Producto $producto): void
    {
        self::activo(Categoria::class, $producto->categoria_id, 'activa');
        $areaId = $producto->getAttribute('area_preparacion_id');
        if (is_int($areaId)) {
            self::activo(Area::class, $areaId, 'activa');
        }
        if ($producto->variante_de_id === null) {
            return;
        }
        $principal = self::activo(Producto::class, $producto->variante_de_id, 'activo');
        $tieneVariantes = $producto->exists && Producto::query()->where('variante_de_id', $producto->id)->exists();
        if ($principal->variante_de_id !== null || $principal->id === $producto->getKey() || $tieneVariantes) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['variante_de_id' => 'Elige un plato principal, no una variante.']);
        }
    }

    private static function comprobarLimites(GrupoDeModificadores $grupo, int $opciones): void
    {
        if ($grupo->maximo < max(1, $grupo->minimo)) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['maximo' => 'El máximo no puede ser menor que el mínimo.']);
        }
        if ($opciones < max(1, $grupo->minimo)) {
            throw ErrorDeCarta::FaltanOpciones->problema();
        }
    }

    private static function opcionesActivas(int $grupoId): int
    {
        return Modificador::query()->where('grupo_id', $grupoId)->where('activo', true)->count();
    }

    private static function exigirSinUso(string $columna, int $id, ErrorDeCarta $error): void
    {
        if (Producto::query()->where($columna, $id)->where('activo', true)->exists()) {
            throw $error->problema();
        }
    }
}
