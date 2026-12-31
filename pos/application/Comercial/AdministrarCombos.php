<?php

namespace Pos\Application\Comercial;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Comercial\ComponenteDeCombo;
use Pos\Infrastructure\Comercial\SustitutoDeCombo;

final class AdministrarCombos
{
    private const string COMBO = 'combo';

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<array{producto_id: int, cantidad_mil: int, sustitutos: list<array{producto_id: int, recargo_cent: int}>}>  $componentes
     */
    public static function crear(array $datos, array $componentes): Producto
    {
        return DB::transaction(function () use ($datos, $componentes): Producto {
            $combo = AdministrarCarta::crearProducto([...$datos, 'tipo' => self::COMBO, 'afectacion_igv' => self::comprobar($componentes)]);
            self::guardar($combo, $componentes);

            return $combo;
        });
    }

    /** @param  list<array{producto_id: int, cantidad_mil: int, sustitutos: list<array{producto_id: int, recargo_cent: int}>}>  $componentes */
    public static function cambiar(int $comboId, array $componentes): void
    {
        DB::transaction(function () use ($comboId, $componentes): void {
            $combo = self::exigir(Producto::query()->lockForUpdate()->findOrFail($comboId));
            $combo->update(['afectacion_igv' => self::comprobar($componentes)]);
            self::guardar($combo, $componentes);
        });
    }

    public static function exigir(Producto $producto): Producto
    {
        return $producto->getAttribute('tipo') === self::COMBO ? $producto : throw ErrorComercial::NoEsCombo->problema();
    }

    public static function usan(int $productoId): bool
    {
        $componentes = ComponenteDeCombo::query()->whereNull('retirado_en')
            ->whereIn('combo_id', Producto::query()->select('id')->where('tipo', self::COMBO)->where('activo', true));

        return $componentes->clone()->where('producto_id', $productoId)->exists()
            || SustitutoDeCombo::query()->where('producto_id', $productoId)->whereNull('retirado_en')->whereIn('componente_id', $componentes->select('id'))->exists();
    }

    /** @param  list<array{producto_id: int, cantidad_mil: int, sustitutos: list<array{producto_id: int, recargo_cent: int}>}>  $componentes */
    private static function comprobar(array $componentes): string
    {
        $afectaciones = [];
        foreach ($componentes as $posicion => $componente) {
            $ids = [$componente['producto_id'], ...array_column($componente['sustitutos'], 'producto_id')];
            if (count($ids) !== count(array_unique($ids))) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ["componentes.$posicion.sustitutos" => 'Quita el plato repetido.']);
            }
            foreach ($ids as $id) {
                $producto = AdministrarCarta::activo(Producto::class, $id, 'activo');
                if ($producto->getAttribute('tipo') === self::COMBO) {
                    throw ErrorComercial::ComboDentroDeCombo->problema();
                }
                $afectaciones[] = (string) $producto->getAttribute('afectacion_igv');
            }
        }
        if (count(array_unique($afectaciones)) !== 1) {
            throw ErrorComercial::ImpuestosDistintos->problema();
        }

        return $afectaciones[0];
    }

    /** @param  list<array{producto_id: int, cantidad_mil: int, sustitutos: list<array{producto_id: int, recargo_cent: int}>}>  $componentes */
    private static function guardar(Producto $combo, array $componentes): void
    {
        $anteriores = ComponenteDeCombo::query()->where('combo_id', $combo->id)->whereNull('retirado_en')->orderBy('orden')->get()->all();
        $vigentes = [];
        foreach ($componentes as $orden => $componente) {
            $posicion = array_find_key($anteriores, fn (ComponenteDeCombo $anterior): bool => $anterior->producto_id === $componente['producto_id']);
            $guardado = $posicion === null
                ? ComponenteDeCombo::query()->create(['combo_id' => $combo->id, 'producto_id' => $componente['producto_id'], 'cantidad_mil' => $componente['cantidad_mil'], 'orden' => $orden])
                : $anteriores[$posicion];
            $guardado->update(['cantidad_mil' => $componente['cantidad_mil'], 'orden' => $orden]);
            unset($anteriores[$posicion ?? -1]);
            $vigentes[] = $guardado->id;
            self::guardarSustitutos($guardado->id, $componente['sustitutos']);
        }
        ComponenteDeCombo::query()->where('combo_id', $combo->id)->whereNull('retirado_en')->whereNotIn('id', $vigentes)->update(['retirado_en' => DB::raw('now()')]);
        Maestros::anotar(AccionComercial::CambiarCombo, $combo, ['componentes' => $componentes]);
    }

    /** @param  list<array{producto_id: int, recargo_cent: int}>  $sustitutos */
    private static function guardarSustitutos(int $componenteId, array $sustitutos): void
    {
        SustitutoDeCombo::query()->where('componente_id', $componenteId)->whereNotIn('producto_id', array_column($sustitutos, 'producto_id'))
            ->whereNull('retirado_en')->update(['retirado_en' => DB::raw('now()')]);
        SustitutoDeCombo::query()->upsert(array_map(fn (array $sustituto): array => [
            'tenant_id' => Tenancy::actual(), 'componente_id' => $componenteId, 'producto_id' => $sustituto['producto_id'],
            'recargo_cent' => $sustituto['recargo_cent'], 'retirado_en' => null,
        ], $sustitutos), ['tenant_id', 'componente_id', 'producto_id'], ['recargo_cent', 'retirado_en']);
    }
}
