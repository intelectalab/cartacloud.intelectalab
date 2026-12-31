<?php

namespace Pos\Application\Carta;

use BackedEnum;
use Closure;
use Core\Audit\Bitacora;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Pos\Application\Configuracion\AccionDeConfiguracion;
use Pos\Infrastructure\Configuracion\DeConfiguracion;
use Pos\Infrastructure\Permisos\DeUnLocal;

final class Maestros
{
    /**
     * @template TModel of Model
     *
     * @param  TModel  $nuevo
     * @param  Closure(TModel): void|null  $comprobar
     * @return TModel
     */
    public static function crear(Model $nuevo, ?Closure $comprobar = null): Model
    {
        return DB::transaction(function () use ($nuevo, $comprobar): Model {
            $comprobar?->__invoke($nuevo);
            $nuevo->save();
            self::anotarCambio('crear', $nuevo, $nuevo->attributesToArray());

            return $nuevo->refresh();
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $clase
     * @param  array<string, mixed>  $datos
     * @param  Closure(TModel): void|null  $comprobar
     * @return TModel
     */
    public static function editar(string $clase, int $id, array $datos, ?Closure $comprobar = null): Model
    {
        return DB::transaction(function () use ($clase, $id, $datos, $comprobar): Model {
            $registro = $clase::query()->lockForUpdate()->findOrFail($id);
            $registro->fill($datos);
            $cambios = $registro->getDirty();
            if ($cambios !== []) {
                $comprobar?->__invoke($registro);
                $antes = array_intersect_key($registro->getRawOriginal(), $cambios);
                $registro->save();
                self::anotarCambio('editar', $registro, ['antes' => $antes, 'despues' => $cambios]);
            }

            return $registro;
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $clase
     * @param  Closure(TModel): void|null  $comprobar
     */
    public static function archivar(string $clase, int $id, string $motivo, string $columna, ?Closure $comprobar = null): void
    {
        DB::transaction(function () use ($clase, $id, $motivo, $columna, $comprobar): void {
            $registro = $clase::query()->lockForUpdate()->findOrFail($id);
            if ($registro->getAttribute($columna) === true) {
                $comprobar?->__invoke($registro);
                $registro->update([$columna => false]);
                self::anotarCambio('archivar', $registro, ['motivo' => $motivo]);
            }
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $clase
     * @param  Closure(TModel): void|null  $comprobar
     */
    public static function reactivar(string $clase, int $id, string $columna, ?Closure $comprobar = null): void
    {
        DB::transaction(function () use ($clase, $id, $columna, $comprobar): void {
            $registro = $clase::query()->lockForUpdate()->findOrFail($id);
            if ($registro->getAttribute($columna) === false) {
                $comprobar?->__invoke($registro);
                $registro->update([$columna => true]);
                self::anotarCambio('reactivar', $registro);
            }
        });
    }

    /** @param  array<string, mixed>  $detalle */
    private static function anotarCambio(string $verbo, Model $registro, array $detalle = []): void
    {
        self::anotar($registro instanceof DeConfiguracion ? AccionDeConfiguracion::from("configuracion.$verbo") : AccionDeCarta::from("carta.$verbo"), $registro, $detalle);
    }

    /** @param  array<string, mixed>  $detalle */
    public static function anotar(BackedEnum $accion, Model $registro, array $detalle = []): void
    {
        $id = $registro->getKey();
        $localId = $registro instanceof DeUnLocal ? $registro->localId() : $registro->getAttribute('local_id');
        Bitacora::registrar($accion, $registro->getTable(), is_int($id) ? $id : 0, $detalle, is_int($localId) ? $localId : null);
    }
}
