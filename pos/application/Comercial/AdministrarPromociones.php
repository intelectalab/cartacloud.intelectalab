<?php

namespace Pos\Application\Comercial;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Comercial\PromocionPorAplicar;
use Pos\Domain\Comercial\ReglaDePromocion;
use Pos\Domain\Comercial\TipoDePromocion;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Comercial\Promocion;
use Pos\Infrastructure\Comercial\UsosDePromociones;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final class AdministrarPromociones
{
    private const array LISTAS = ['producto_ids', 'categoria_ids', 'canales', 'dias'];

    private const array PROPIAS_DEL_TIPO = [
        'porcentaje' => ['porcentaje_bp'], 'monto' => ['monto_cent'], 'nxm' => ['lleva', 'paga'], 'precio_fijo' => ['precio_cent'],
    ];

    private const array FIJAS_AL_USARSE = ['tipo', 'regla', 'desde', 'locales', 'requiere_cupon'];

    /** @param  array<string, mixed>  $datos */
    public static function crear(array $datos): Promocion
    {
        $datos = self::preparar($datos);
        if ($datos['desde'] < Calendario::hoy()) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['desde' => 'Elige hoy o una fecha futura.']);
        }

        return Maestros::crear(new Promocion(self::comoColumnas($datos)), self::comprobar(...));
    }

    /** @param  array<string, mixed>  $datos */
    public static function editar(int $id, array $datos): Promocion
    {
        return DB::transaction(function () use ($id, $datos): Promocion {
            $promocion = Promocion::query()->lockForUpdate()->findOrFail($id);
            $completos = self::comoColumnas(self::preparar([...self::comoDatos($promocion), ...$datos]));
            $propuesta = $promocion->replicate()->fill($completos);
            $cambian = array_filter(self::FIJAS_AL_USARSE, fn (string $columna): bool => $propuesta->getAttribute($columna) != $promocion->getAttribute($columna));
            if ($cambian !== [] && UsosDePromociones::tiene($id)) {
                throw ErrorComercial::PromocionUsada->problema();
            }

            return Maestros::editar(Promocion::class, $id, $completos, self::comprobar(...));
        });
    }

    public static function archivar(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            Maestros::archivar(Promocion::class, $id, $motivo, 'activa');
            Promocion::query()->whereKey($id)->whereNull('archivada_en')->update(['archivada_en' => DB::raw('now()')]);
        });
    }

    public static function reactivar(int $id): void
    {
        DB::transaction(function () use ($id): void {
            Maestros::reactivar(Promocion::class, $id, 'activa');
            Promocion::query()->whereKey($id)->update(['archivada_en' => null]);
        });
    }

    /** @return array<string, mixed> */
    public static function comoDatos(Promocion $promocion): array
    {
        return [
            ...$promocion->only(['nombre', 'tipo', 'regla', 'requiere_cupon', 'usos_maximos', 'usos_por_cliente']),
            'desde' => $promocion->desde->setTimezone(Calendario::ZONA)->toDateString(),
            'hasta' => $promocion->hasta?->setTimezone(Calendario::ZONA)->subDay()->toDateString(),
            'locales' => self::idsDe($promocion->getAttribute('locales')),
        ];
    }

    public static function enElLocal(CarbonImmutable $instante): string
    {
        return $instante->setTimezone(Calendario::ZONA)->format('Y-m-d\TH:i:s');
    }

    public static function porAplicar(Promocion $promocion): PromocionPorAplicar
    {
        return PromocionPorAplicar::desde([
            'id' => $promocion->exists ? $promocion->id : 0, 'tipo' => $promocion->tipo, 'regla' => $promocion->regla,
            'desde' => self::enElLocal($promocion->desde), 'hasta' => $promocion->hasta === null ? null : self::enElLocal($promocion->hasta),
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private static function preparar(array $datos): array
    {
        $regla = is_array($datos['regla'] ?? null) ? $datos['regla'] : [];
        $propias = self::PROPIAS_DEL_TIPO[$datos['tipo']] ?? [];
        $ajenas = array_diff(array_merge(...array_values(self::PROPIAS_DEL_TIPO)), $propias);
        $completa = [];
        foreach (ReglaDePromocion::CLAVES as $clave) {
            $completa[$clave] = in_array($clave, $ajenas, true) ? null : ($regla[$clave] ?? (in_array($clave, self::LISTAS, true) ? [] : null));
        }

        return ['hasta' => null, 'locales' => [], 'requiere_cupon' => false, 'usos_maximos' => null, 'usos_por_cliente' => null, ...$datos, 'regla' => $completa];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private static function comoColumnas(array $datos): array
    {
        if ($datos['hasta'] !== null && $datos['hasta'] < $datos['desde']) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['hasta' => 'Elige una fecha final igual o posterior a la inicial.']);
        }

        return [
            ...$datos,
            'desde' => self::medianoche($datos['desde']),
            'hasta' => $datos['hasta'] === null ? null : self::medianoche($datos['hasta'], 1),
            'locales' => empty($datos['locales']) ? null : '{'.implode(',', array_map(intval(...), $datos['locales'])).'}',
        ];
    }

    private static function medianoche(string $fecha, int $dias = 0): string
    {
        return CarbonImmutable::parse($fecha, Calendario::ZONA)->addDays($dias)->utc()->format('Y-m-d H:i:sP');
    }

    private static function comprobar(Promocion $promocion): void
    {
        $regla = $promocion->regla;
        $locales = self::idsDe($promocion->getAttribute('locales'));
        $motivo = match (true) {
            Producto::query()->whereIn('id', $regla['producto_ids'])->count() !== count($regla['producto_ids']) => 'regla.producto_ids',
            Categoria::query()->whereIn('id', $regla['categoria_ids'])->count() !== count($regla['categoria_ids']) => 'regla.categoria_ids',
            Local::query()->whereIn('id', $locales)->count() !== count($locales) => 'locales',
            default => null,
        };
        if ($motivo !== null) {
            throw Problema::de(CodigoDeError::RelacionInvalida, [$motivo => 'Una de las opciones elegidas ya no está disponible.']);
        }
        try {
            self::porAplicar($promocion);
        } catch (CalculoInvalido) {
            throw Problema::de(CodigoDeError::DatosInvalidos, match (true) {
                ($regla['hora_desde'] === null) !== ($regla['hora_hasta'] === null) => ['regla.hora_hasta' => 'Escribe la hora de inicio y la de fin, o ninguna.'],
                $promocion->tipo === TipoDePromocion::LlevaPaga->value => ['regla.paga' => 'Lo que paga debe ser menor que lo que lleva.'],
                default => ['regla.'.(self::PROPIAS_DEL_TIPO[$promocion->tipo][0] ?? 'porcentaje_bp') => 'Escribe el valor del descuento.'],
            });
        }
    }

    /** @return list<int> */
    public static function idsDe(mixed $arreglo): array
    {
        $contenido = is_string($arreglo) ? trim($arreglo, '{}') : '';

        return $contenido === '' ? [] : array_map(intval(...), explode(',', $contenido));
    }
}
