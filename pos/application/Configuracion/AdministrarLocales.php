<?php

namespace Pos\Application\Configuracion;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Configuracion\Impresora;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Permisos\Local;

final class AdministrarLocales
{
    public static function archivarLocal(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $activos = Local::query()->where('activo', true)->orderBy('id')->lockForUpdate()->pluck('id');
            Maestros::archivar(Local::class, $id, $motivo, 'activo', function () use ($id, $activos): void {
                if ($activos->count() === 1) {
                    throw ErrorDeConfiguracion::UltimoLocal->problema();
                }
                self::exigirSin(ErrorDeConfiguracion::LocalEnUso, self::turnos()->where('local_id', $id), self::cuentas()->where('local_id', $id));
            });
        });
    }

    public static function archivarCaja(int $id, string $motivo): void
    {
        Maestros::archivar(Caja::class, $id, $motivo, 'activa', fn () => self::exigirSin(
            ErrorDeConfiguracion::CajaEnUso,
            self::turnos()->where('caja_id', $id),
            self::de('ambiente')->where('caja_id', $id)->where('activo', true),
            self::de('dispositivo')->where('caja_id', $id)->whereNull('revocado_en'),
        ));
    }

    public static function archivarAmbiente(int $id, string $motivo): void
    {
        Maestros::archivar(Ambiente::class, $id, $motivo, 'activo', fn () => self::exigirSin(
            ErrorDeConfiguracion::AmbienteEnUso,
            self::de('mesa')->where('ambiente_id', $id)->where('activa', true),
        ));
    }

    public static function archivarMesa(int $id, string $motivo): void
    {
        Maestros::archivar(Mesa::class, $id, $motivo, 'activa', fn () => self::exigirSin(
            ErrorDeConfiguracion::MesaEnUso,
            self::cuentas()->where('mesa_id', $id),
        ));
    }

    public static function comprobarCaja(Caja $caja): void
    {
        AdministrarCarta::activo(Local::class, $caja->local_id, 'activo');
    }

    public static function comprobarAmbiente(Ambiente $ambiente): void
    {
        AdministrarCarta::activo(Local::class, $ambiente->local_id, 'activo');
        if (AdministrarCarta::activo(Caja::class, $ambiente->caja_id, 'activa')->local_id !== $ambiente->local_id) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['caja_id' => 'Elige una caja del mismo local.']);
        }
    }

    public static function comprobarMesa(Mesa $mesa): void
    {
        $ambiente = AdministrarCarta::activo(Ambiente::class, $mesa->ambiente_id, 'activo');
        if ($mesa->exists && Ambiente::query()->whereKey($mesa->getRawOriginal('ambiente_id'))->value('local_id') !== $ambiente->local_id) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['ambiente_id' => 'Elige un ambiente del mismo local.']);
        }
    }

    public static function comprobarImpresora(Impresora $impresora): void
    {
        AdministrarCarta::activo(Local::class, $impresora->local_id, 'activo');
        if ($impresora->area_preparacion_id !== null && AdministrarCarta::activo(Area::class, $impresora->area_preparacion_id, 'activa')->local_id !== $impresora->local_id) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['area_preparacion_id' => 'Elige un área del mismo local.']);
        }
        $falta = match (true) {
            $impresora->conexion === 'sistema' && $impresora->nombre_sistema === null => ['nombre_sistema' => 'Elige la impresora de la computadora.'],
            $impresora->conexion !== 'sistema' && $impresora->ip === null => ['ip' => 'Escribe la dirección IP de la impresora.'],
            default => [],
        };
        if ($falta !== []) {
            throw Problema::de(CodigoDeError::DatosInvalidos, $falta);
        }
    }

    private static function exigirSin(ErrorDeConfiguracion $error, Builder ...$usos): void
    {
        foreach ($usos as $uso) {
            if ($uso->exists()) {
                throw $error->problema();
            }
        }
    }

    private static function turnos(): Builder
    {
        return self::de('turno_caja')->where('estado', '<>', 'cerrado');
    }

    private static function cuentas(): Builder
    {
        return self::de('venta')->where('estado', 'abierta');
    }

    private static function de(string $tabla): Builder
    {
        return DB::table($tabla)->where('tenant_id', Tenancy::actual());
    }
}
