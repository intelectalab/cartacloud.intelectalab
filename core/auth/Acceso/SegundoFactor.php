<?php

namespace Core\Auth\Acceso;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

final readonly class SegundoFactor
{
    public function __construct(private Google2FA $codigos) {}

    /** @return array{secreto: string, direccion: string} */
    public function preparar(): array
    {
        $cuenta = Accesos::cuentaDe(PersonaActual::exigir());
        if ($cuenta->segundo_factor_activo_en !== null) {
            throw ErrorDeAcceso::SegundoFactorActivo->problema();
        }
        $secreto = $this->codigos->generateSecretKey(32);
        $cuenta->update(['segundo_factor_secreto' => $secreto]);

        return ['secreto' => $secreto, 'direccion' => $this->codigos->getQRCodeUrl(config()->string('app.name'), $cuenta->correo, $secreto)];
    }

    public function confirmar(string $codigo): void
    {
        DB::transaction(function () use ($codigo): void {
            $cuenta = Accesos::cuentaDe(PersonaActual::exigir());
            if ($cuenta->segundo_factor_activo_en !== null) {
                throw ErrorDeAcceso::SegundoFactorActivo->problema();
            }
            if ($cuenta->segundo_factor_secreto === null || ! $this->gastar($cuenta, $codigo)) {
                throw ErrorDeAcceso::CodigoInvalido->problema();
            }
            Cuenta::query()->whereKey($cuenta->id)->update(['segundo_factor_activo_en' => DB::raw('now()')]);
            Bitacora::registrar(AccionDeAcceso::ActivarSegundoFactor, 'usuario', PersonaActual::exigir());
        });
    }

    public function quitar(string $contrasena, string $equipo): void
    {
        $cuenta = Accesos::cuentaDe(PersonaActual::exigir());
        $intentos = new Intentos($cuenta->correo, $equipo);
        $intentos->contar();
        if (! Hash::check($contrasena, (string) $cuenta->contrasena_hash)) {
            throw ErrorDeAcceso::CodigoInvalido->problema();
        }
        $intentos->olvidar();
        DB::transaction(function () use ($cuenta): void {
            self::borrar($cuenta->id);
            Bitacora::registrar(AccionDeAcceso::QuitarSegundoFactor, 'usuario', PersonaActual::exigir());
        });
    }

    public static function borrar(int $cuentaId): void
    {
        Cuenta::query()->whereKey($cuentaId)->update(['segundo_factor_secreto' => null, 'segundo_factor_activo_en' => null]);
    }

    public function gastar(Cuenta $cuenta, string $codigo): bool
    {
        if (preg_match('/^\d{6}$/', $codigo) !== 1) {
            return false;
        }
        $paso = $this->codigos->verifyKeyNewer((string) $cuenta->segundo_factor_secreto, $codigo, $cuenta->segundo_factor_paso);

        return is_int($paso) && Cuenta::query()->whereKey($cuenta->id)->where('segundo_factor_paso', '<', $paso)
            ->update(['segundo_factor_paso' => $paso]) === 1;
    }
}
