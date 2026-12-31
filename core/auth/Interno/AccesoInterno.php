<?php

namespace Core\Auth\Interno;

use Core\Api\Problema;
use Core\Auth\Acceso\Cuenta;
use Core\Auth\Acceso\EnlacePorCorreo;
use Core\Auth\Acceso\ErrorDeAcceso;
use Core\Auth\Acceso\Intentos;
use Core\Auth\Acceso\SegundoFactor;
use Core\Auth\Acceso\Token;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final readonly class AccesoInterno
{
    private const string HASH_DE_RELLENO = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(private SegundoFactor $segundoFactor) {}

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
            if ($operador->suspendido_en !== null) {
                throw ErrorDeAcceso::CorreoEnUso->problema();
            }
            self::anularEnlaces($operador->id);
            $token = Token::nuevo();
            $enlaceId = DB::table('nucleo.operador_enlace')->insertGetId([
                'operador_id' => $operador->id, 'token_hash' => Token::resumen($token),
                'vence_en' => Carbon::now()->addHours(config()->integer('acceso.horas_de_enlace'))->toIso8601String(),
            ]);
            RegistroDelEquipo::anotar(AccionDelEquipo::Invitar, "operador:$operador->id");
            EnlacePorCorreo::encolar("acceso-interno:$enlaceId", $correo, config()->string('acceso.direccion_del_panel_interno')."/crear-contrasena#$token");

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
            SegundoFactor::borrar($operador->cuenta_id);
            self::cerrarSesiones($operador->id);
        });
    }

    public static function suspender(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $operador = Operador::query()->lockForUpdate()->findOrFail($id);
            if ($id === EquipoInterno::exigir()) {
                throw ErrorDeAcceso::AccesoPropio->problema();
            }
            if ($operador->suspendido_en === null) {
                Operador::query()->whereKey($id)->update(['suspendido_en' => DB::raw('now()'), 'suspendido_motivo' => $motivo]);
                self::cerrarSesiones($id);
                self::anularEnlaces($id);
                RegistroDelEquipo::anotar(AccionDelEquipo::Suspender, "operador:$id", ['motivo' => $motivo]);
            }
        });
    }

    public static function reactivar(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $operador = Operador::query()->lockForUpdate()->findOrFail($id);
            if ($operador->suspendido_en !== null) {
                $operador->update(['suspendido_en' => null, 'suspendido_motivo' => null]);
                RegistroDelEquipo::anotar(AccionDelEquipo::Reactivar, "operador:$id");
            }
        });
    }

    /** @return array{token: string, vence_en: string} */
    public function entrar(string $correo, string $contrasena, ?string $codigo, string $equipo): array
    {
        $correo = Str::lower(trim($correo));
        $intentos = new Intentos("interno:$correo", $equipo);
        $intentos->contar();
        $operador = self::operadorDe($correo);
        $cuenta = $operador === null ? null : Cuenta::query()->find($operador->cuenta_id);
        $guardada = $cuenta?->contrasena_hash;
        $coincide = Hash::check($contrasena, $guardada ?? self::HASH_DE_RELLENO);
        if ($operador === null || $cuenta === null || $guardada === null || ! $coincide || $operador->suspendido_en !== null) {
            throw self::rechazo($operador);
        }
        if ($cuenta->segundo_factor_activo_en !== null) {
            if ($codigo === null) {
                throw ErrorDeAcceso::FaltaSegundoFactor->problema();
            }
            if (! $this->segundoFactor->gastar($cuenta, $codigo)) {
                throw self::rechazo($operador);
            }
        }
        $intentos->olvidar();
        $token = Token::nuevo();
        $vence = Carbon::now()->addHours(config()->integer('acceso.horas_de_sesion'))->toIso8601String();
        DB::table('nucleo.operador_sesion')->insert(['operador_id' => $operador->id, 'token_hash' => Token::resumen($token), 'vence_en' => $vence]);
        RegistroDelEquipo::anotar(AccionDelEquipo::Entrar, "operador:$operador->id");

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

    private static function rechazo(?Operador $operador): Problema
    {
        if ($operador !== null) {
            RegistroDelEquipo::anotar(AccionDelEquipo::Fallar, "operador:$operador->id");
        }

        return ErrorDeAcceso::CredencialesInvalidas->problema();
    }

    private static function cerrarSesiones(int $operadorId): void
    {
        self::sesionesAbiertas()->where('operador_id', $operadorId)->update(['cerrada_en' => DB::raw('now()')]);
    }

    private static function anularEnlaces(int $operadorId): void
    {
        DB::table('nucleo.operador_enlace')->where('operador_id', $operadorId)->whereNull('usado_en')->whereNull('anulado_en')->update(['anulado_en' => DB::raw('now()')]);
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
