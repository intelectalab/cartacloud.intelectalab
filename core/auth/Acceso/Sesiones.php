<?php

namespace Core\Auth\Acceso;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final readonly class Sesiones
{
    private const string HASH_DE_RELLENO = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(private SegundoFactor $segundoFactor) {}

    /** @return array{token: string, vence_en: string} */
    public function entrar(string $correo, string $contrasena, ?string $codigo, string $equipo): array
    {
        $correo = Str::lower(trim($correo));
        $intentos = new Intentos($correo, $equipo);
        $intentos->contar();

        $cuenta = Cuenta::query()->whereRaw('lower(correo) = ?', [$correo])->first();
        $coincide = Hash::check($contrasena, $cuenta->contrasena_hash ?? self::HASH_DE_RELLENO);
        $membresia = $cuenta === null ? null : Membresia::query()->where('cuenta_id', $cuenta->id)->whereNull('suspendida_en')->first();
        if ($cuenta === null || $membresia === null) {
            throw ErrorDeAcceso::CredencialesInvalidas->problema();
        }

        Tenancy::fijar($membresia->tenant_id);
        PersonaActual::fijar($membresia->usuario_id);
        $conSegundoFactor = $cuenta->segundo_factor_activo_en !== null;
        if ($coincide && $cuenta->contrasena_hash !== null && $conSegundoFactor && $codigo === null) {
            throw ErrorDeAcceso::FaltaSegundoFactor->problema();
        }
        if (! $coincide || $cuenta->contrasena_hash === null || ($conSegundoFactor && ! $this->segundoFactor->gastar($cuenta, (string) $codigo))) {
            Bitacora::registrar(AccionDeAcceso::Fallar, 'usuario', $membresia->usuario_id);
            throw ErrorDeAcceso::CredencialesInvalidas->problema();
        }

        $intentos->olvidar();

        return DB::transaction(function () use ($membresia): array {
            $token = Token::nuevo();
            $vence = Carbon::now()->addHours(config()->integer('acceso.horas_de_sesion'));
            Sesion::query()->create(['membresia_id' => $membresia->id, 'token_hash' => Token::resumen($token), 'vence_en' => $vence->toIso8601String()]);
            Bitacora::registrar(AccionDeAcceso::Entrar, 'usuario', $membresia->usuario_id);

            return ['token' => $token, 'vence_en' => $vence->toIso8601String()];
        });
    }

    public function membresiaDe(string $token): ?Membresia
    {
        return Membresia::query()->whereNull('suspendida_en')->whereIn('id', Sesion::query()->select('membresia_id')
            ->where('token_hash', Token::resumen($token))->whereNull('cerrada_en')->whereRaw('vence_en > now()'))->first();
    }

    public function salir(string $token): void
    {
        DB::transaction(function () use ($token): void {
            Sesion::query()->where('token_hash', Token::resumen($token))->whereNull('cerrada_en')->update(['cerrada_en' => DB::raw('now()')]);
            Bitacora::registrar(AccionDeAcceso::Salir, 'usuario', PersonaActual::exigir());
        });
    }

    public static function cerrarTodas(int $membresiaId): void
    {
        Sesion::query()->where('membresia_id', $membresiaId)->whereNull('cerrada_en')->update(['cerrada_en' => DB::raw('now()')]);
    }
}
