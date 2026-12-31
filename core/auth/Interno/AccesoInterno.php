<?php

namespace Core\Auth\Interno;

use Core\Auth\Acceso\Cuenta;
use Core\Auth\Acceso\ErrorDeAcceso;
use Core\Auth\Acceso\Intentos;
use Core\Auth\Acceso\Token;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class AccesoInterno
{
    private const string HASH_DE_RELLENO = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public static function invitar(string $nombre, string $correo): string
    {
        $correo = Str::lower(trim($correo));

        return DB::transaction(function () use ($nombre, $correo): string {
            $operador = self::operadorDe($correo);
            if ($operador === null) {
                if (Cuenta::query()->insertOrIgnore(['correo' => $correo]) === 0) {
                    throw ErrorDeAcceso::CorreoEnUso->problema();
                }
                $operador = Operador::query()->create(['cuenta_id' => Cuenta::query()->where('correo', $correo)->valueOrFail('id'), 'nombre' => $nombre]);
            }
            DB::table('nucleo.operador_enlace')->where('operador_id', $operador->id)->whereNull('usado_en')->whereNull('anulado_en')->update(['anulado_en' => DB::raw('now()')]);
            $token = Token::nuevo();
            DB::table('nucleo.operador_enlace')->insert([
                'operador_id' => $operador->id, 'token_hash' => Token::resumen($token),
                'vence_en' => Carbon::now()->addHours(config()->integer('acceso.horas_de_enlace'))->toIso8601String(),
            ]);

            return $token;
        });
    }

    public static function crearContrasena(string $token, string $contrasena): void
    {
        DB::transaction(function () use ($token, $contrasena): void {
            $enlace = DB::table('nucleo.operador_enlace')->where('token_hash', Token::resumen($token))->lockForUpdate()
                ->whereNull('usado_en')->whereNull('anulado_en')->whereRaw('vence_en > now()')->first();
            $operador = $enlace === null ? null : Operador::query()->whereKey($enlace->operador_id)->whereNull('suspendido_en')->first();
            if ($enlace === null || $operador === null) {
                throw ErrorDeAcceso::EnlaceVencido->problema();
            }
            DB::table('nucleo.operador_enlace')->where('id', $enlace->id)->update(['usado_en' => DB::raw('now()')]);
            Cuenta::query()->whereKey($operador->cuenta_id)->update(['contrasena_hash' => Hash::make($contrasena)]);
            self::sesionesAbiertas()->where('operador_id', $operador->id)->update(['cerrada_en' => DB::raw('now()')]);
        });
    }

    /** @return array{token: string, vence_en: string} */
    public static function entrar(string $correo, string $contrasena, string $equipo): array
    {
        $correo = Str::lower(trim($correo));
        $intentos = new Intentos("interno:$correo", $equipo);
        $intentos->contar();
        $operador = self::operadorDe($correo);
        $guardada = $operador === null ? null : Cuenta::query()->whereKey($operador->cuenta_id)->value('contrasena_hash');
        $coincide = Hash::check($contrasena, is_string($guardada) ? $guardada : self::HASH_DE_RELLENO);
        if ($operador === null || ! is_string($guardada) || ! $coincide || $operador->suspendido_en !== null) {
            throw ErrorDeAcceso::CredencialesInvalidas->problema();
        }
        $intentos->olvidar();
        $token = Token::nuevo();
        $vence = Carbon::now()->addHours(config()->integer('acceso.horas_de_sesion'))->toIso8601String();
        DB::table('nucleo.operador_sesion')->insert(['operador_id' => $operador->id, 'token_hash' => Token::resumen($token), 'vence_en' => $vence]);

        return ['token' => $token, 'vence_en' => $vence];
    }

    public static function salir(string $token): void
    {
        self::sesionesAbiertas()->where('token_hash', Token::resumen($token))->update(['cerrada_en' => DB::raw('now()')]);
    }

    public static function operadorConSesion(string $token): ?Operador
    {
        return Operador::query()->whereNull('suspendido_en')
            ->whereIn('id', self::sesionesAbiertas()->select('operador_id')->where('token_hash', Token::resumen($token))->whereRaw('vence_en > now()'))->first();
    }

    private static function sesionesAbiertas(): Builder
    {
        return DB::table('nucleo.operador_sesion')->whereNull('cerrada_en');
    }

    private static function operadorDe(string $correo): ?Operador
    {
        return Operador::query()->whereIn('cuenta_id', Cuenta::query()->select('id')->where('correo', $correo))->first();
    }
}
