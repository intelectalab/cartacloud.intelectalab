<?php

namespace Pos\Application\Comercial;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Comercial\ReglaDeMaridaje;

final class AdministrarReglasDeMaridaje
{
    /** @param  array<string, mixed>  $datos */
    public static function crear(array $datos): ReglaDeMaridaje
    {
        return Maestros::crear(new ReglaDeMaridaje($datos), self::comprobar(...));
    }

    /** @param  array<string, mixed>  $datos */
    public static function editar(int $id, array $datos): ReglaDeMaridaje
    {
        return Maestros::editar(ReglaDeMaridaje::class, $id, $datos, self::comprobar(...));
    }

    public static function archivar(int $id, string $motivo): void
    {
        Maestros::archivar(ReglaDeMaridaje::class, $id, $motivo, 'activa');
    }

    public static function reactivar(int $id): void
    {
        Maestros::reactivar(ReglaDeMaridaje::class, $id, 'activa', self::comprobar(...));
    }

    private static function comprobar(ReglaDeMaridaje $regla): void
    {
        if ($regla->producto_id === $regla->sugerir_producto_id) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['sugerir_producto_id' => 'Elige un plato distinto.']);
        }
        AdministrarCarta::activo(Producto::class, $regla->producto_id, 'activo');
        AdministrarCarta::activo(Producto::class, $regla->sugerir_producto_id, 'activo');
        $repetida = ReglaDeMaridaje::query()->where('producto_id', $regla->producto_id)->where('sugerir_producto_id', $regla->sugerir_producto_id)
            ->where('activa', true)->when($regla->exists, fn ($otras) => $otras->whereKeyNot($regla->id))->exists();
        if ($repetida) {
            throw ErrorComercial::ReglaRepetida->problema();
        }
    }
}
