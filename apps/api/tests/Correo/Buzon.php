<?php

namespace Tests\Correo;

use Core\Notify\Conexion;
use Core\Notify\DatosDeConexion;
use Core\Notify\ModoDeConexion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use stdClass;

final class Buzon
{
    public const string CLAVE = 'clave-falsa-de-prueba-0123456789';

    public static function conectar(ModoDeConexion $modo = ModoDeConexion::Api): void
    {
        $smtp = $modo === ModoDeConexion::Smtp;
        Conexion::reemplazar(new DatosDeConexion($modo, self::CLAVE, 'hola@ejemplo.com', 'La Empresa', $smtp ? 'cuenta@ejemplo.com' : null, $smtp ? 587 : null));
    }

    public static function acepta(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.elasticemail.com/*' => Http::response(['state' => 'Pending', 'data' => ['TransactionId' => 'tx-1', 'MessageId' => 'm-1']], 202)]);
    }

    public static function rechaza(int $estado, string $codigo): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.elasticemail.com/*' => Http::response(['code' => $codigo, 'status' => $estado], $estado, ['Content-Type' => 'application/problem+json'])]);
    }

    public static function envio(string $clave = 'aviso:1'): stdClass
    {
        return DB::table('nucleo.correo_envio')->where('clave', $clave)->sole();
    }

    public static function pasa(string $intervalo): void
    {
        DB::table('nucleo.correo_envio')->update([
            'proximo_intento_en' => DB::raw("proximo_intento_en - interval '$intervalo'"),
            'creado_en' => DB::raw("creado_en - interval '$intervalo'"),
            'vence_en' => DB::raw("vence_en - interval '$intervalo'"),
        ]);
    }
}
