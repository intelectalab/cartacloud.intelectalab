<?php

namespace Pos\Application\Avisos;

use Core\Auth\Interno\CorreosDelEquipo;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Tenancy\Tenancy;
use Core\Billing\Suscripcion;
use Core\Notify\Correo;
use Core\Notify\Mensaje;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Pos\Application\Empresas\DuenoDeEmpresa;

final class AvisosPorCorreo
{
    private const int INTERESADOS_POR_HORA = 30;

    private const int UNA_HORA = 3600;

    public static function localesSinFacturar(int $nuevas): void
    {
        if ($nuevas === 0) {
            return;
        }
        $ultima = EquipoInterno::ejecutar(fn (): int => (int) DB::table('alerta_local')->max('id'));
        $cuantos = $nuevas === 1 ? 'Un local dejó' : "$nuevas locales dejaron";
        self::alEquipo("alertas:$ultima", 'local_sin_facturar', "$cuantos de facturar", [
            "$cuantos de emitir comprobantes hace varios días. Llama para saber qué pasó y anota lo que te digan.",
        ], 'Ver las alertas', '/alertas');
    }

    public static function nuevoInteresado(string $nombre, ?string $local): void
    {
        $quien = $local === null ? $nombre : "$nombre, de $local,";
        RateLimiter::attempt('correo:interesados', self::INTERESADOS_POR_HORA, function () use ($quien): void {
            self::alEquipo('interesado:'.Str::uuid()->toString(), 'interesado', 'Hay un nuevo interesado', [
                "$quien pidió una demo en el sitio web. Contáctalo hoy.",
            ], 'Ver interesados', '/interesados');
        }, self::UNA_HORA);
    }

    public static function resumenDelDia(string $dia, string $texto): void
    {
        $correo = Suscripcion::estado()->permiteGuardar() ? DuenoDeEmpresa::ver()['correo'] ?? null : null;
        if ($correo === null) {
            return;
        }
        $fecha = Carbon::parse($dia)->format('d/m/Y');
        Correo::encolar('resumen:'.Tenancy::actual().":$dia", 'resumen_diario', new Mensaje(
            $correo, "Tu resumen del $fecha", [$texto], 'Ver el detalle', config()->string('acceso.direccion_del_panel').'/pronostico',
        ));
    }

    /** @param  non-empty-list<string>  $parrafos */
    private static function alEquipo(string $clave, string $tipo, string $asunto, array $parrafos, string $boton, string $ruta): void
    {
        foreach (CorreosDelEquipo::activos() as $operador => $correo) {
            Correo::encolar("$clave:$operador", $tipo, new Mensaje(
                $correo, $asunto, $parrafos, $boton, config()->string('acceso.direccion_del_panel_interno').$ruta,
            ));
        }
    }
}
