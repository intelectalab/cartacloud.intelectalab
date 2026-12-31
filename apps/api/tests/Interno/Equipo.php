<?php

namespace Tests\Interno;

use Core\Auth\Interno\AccesoInterno;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

final class Equipo
{
    public const string CLAVE = 'clave-del-equipo-1';

    private static ?string $token = null;

    private static ?string $secreto = null;

    public static function preparar(): void
    {
        self::$token = null;
        self::$secreto = null;
        AccesoInterno::crearContrasena(AccesoInterno::invitar('Geral', 'geral@ejemplo.com'), self::CLAVE);
    }

    /** @param  array<string, mixed>  $cambios */
    public static function entrar(array $cambios = []): TestResponse
    {
        return test()->postJson('v1/backoffice/sesion', ['correo' => 'Geral@ejemplo.com ', 'contrasena' => self::CLAVE, ...$cambios]);
    }

    public static function codigo(int $avance = 0): string
    {
        $codigos = new Google2FA;

        return $codigos->oathTotp((string) self::$secreto, $codigos->getTimestamp() + $avance);
    }

    public static function token(): string
    {
        if (self::$token === null) {
            self::$token = self::entrar()->assertCreated()->json('token');
            $con = test()->withToken(self::$token);
            self::$secreto = $con->postJson('v1/backoffice/sesion/segundo-factor')->assertOk()->json('secreto');
            $con->postJson('v1/backoffice/sesion/segundo-factor/confirmacion', ['codigo' => self::codigo()])->assertNoContent();
        }

        return self::$token;
    }

    /** @param  array<string, mixed>  $datos */
    public static function pide(string $metodo, string $uri, array $datos = []): TestResponse
    {
        return test()->withToken(self::token())->json($metodo, "v1/backoffice/$uri", $datos);
    }
}
