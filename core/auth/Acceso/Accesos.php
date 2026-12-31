<?php

namespace Core\Auth\Acceso;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class Accesos
{
    public static function crearEnlace(int $usuarioId, string $correo): string
    {
        return DB::transaction(function () use ($usuarioId, $correo): string {
            $membresia = self::membresiaDe($usuarioId) ?? self::abrir($usuarioId, $correo);
            self::anularEnlaces($membresia->id);
            $token = Token::nuevo();
            $enlace = Enlace::query()->create([
                'membresia_id' => $membresia->id,
                'token_hash' => Token::resumen($token),
                'vence_en' => Carbon::now()->addHours(config()->integer('acceso.horas_de_enlace'))->toIso8601String(),
            ]);
            Bitacora::registrar(AccionDeAcceso::CrearEnlace, 'usuario', $usuarioId);
            EnlacePorCorreo::encolar(
                "acceso:$enlace->id", Cuenta::query()->findOrFail($membresia->cuenta_id)->correo,
                config()->string('acceso.direccion_del_panel')."/crear-contrasena#$token",
            );

            return $token;
        });
    }

    public static function crearContrasena(string $token, string $contrasena): void
    {
        DB::transaction(function () use ($token, $contrasena): void {
            $enlace = Enlace::query()->where('token_hash', Token::resumen($token))->lockForUpdate()
                ->whereNull('usado_en')->whereNull('anulado_en')->whereRaw('vence_en > now()')->first();
            $membresia = $enlace === null ? null : Membresia::query()->whereKey($enlace->membresia_id)->whereNull('suspendida_en')->first();
            if ($enlace === null || $membresia === null) {
                throw ErrorDeAcceso::EnlaceVencido->problema();
            }

            Enlace::query()->whereKey($enlace->id)->update(['usado_en' => DB::raw('now()')]);
            Cuenta::query()->whereKey($membresia->cuenta_id)->update(['contrasena_hash' => Hash::make($contrasena)]);
            SegundoFactor::borrar($membresia->cuenta_id);
            Sesiones::cerrarTodas($membresia->id);
            Tenancy::fijar($membresia->tenant_id);
            PersonaActual::fijar($membresia->usuario_id);
            Bitacora::registrar(AccionDeAcceso::CrearContrasena, 'usuario', $membresia->usuario_id);
        });
    }

    public static function suspender(int $usuarioId): void
    {
        $membresia = self::membresiaDe($usuarioId);
        if ($membresia !== null) {
            Membresia::query()->whereKey($membresia->id)->update(['suspendida_en' => DB::raw('now()')]);
            Sesiones::cerrarTodas($membresia->id);
            self::anularEnlaces($membresia->id);
        }
    }

    public static function reanudar(int $usuarioId): void
    {
        Membresia::query()->where('tenant_id', Tenancy::actual())->where('usuario_id', $usuarioId)->update(['suspendida_en' => null]);
    }

    public static function correoDe(int $usuarioId): ?string
    {
        $membresia = self::membresiaDe($usuarioId);

        return $membresia === null ? null : Cuenta::query()->findOrFail($membresia->cuenta_id)->correo;
    }

    public static function cuentaDe(int $usuarioId): Cuenta
    {
        $membresia = self::membresiaDe($usuarioId);

        return Cuenta::query()->findOrFail($membresia?->cuenta_id);
    }

    private static function anularEnlaces(int $membresiaId): void
    {
        Enlace::query()->where('membresia_id', $membresiaId)->whereNull('usado_en')->whereNull('anulado_en')->update(['anulado_en' => DB::raw('now()')]);
    }

    private static function abrir(int $usuarioId, string $correo): Membresia
    {
        $correo = Str::lower(trim($correo));
        $creadas = Cuenta::query()->insertOrIgnore(['correo' => $correo]);
        if ($creadas === 0) {
            throw ErrorDeAcceso::CorreoEnUso->problema();
        }

        return Membresia::query()->create([
            'tenant_id' => Tenancy::actual(),
            'cuenta_id' => Cuenta::query()->where('correo', $correo)->valueOrFail('id'),
            'usuario_id' => $usuarioId,
        ]);
    }

    private static function membresiaDe(int $usuarioId): ?Membresia
    {
        return Membresia::query()->where('tenant_id', Tenancy::actual())->where('usuario_id', $usuarioId)->first();
    }
}
