<?php

namespace Core\Billing;

use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Suscripcion
{
    private const array CAMPOS = ['plan', 'estado_suscripcion', 'mensualidad_cent'];

    public static function estado(): EstadoDeSuscripcion
    {
        return EstadoDeSuscripcion::from((string) DB::table('empresa')->where('id', Tenancy::actual())->value('estado_suscripcion'));
    }

    public static function exigirQuePuedaGuardar(): void
    {
        if (! self::estado()->permiteGuardar()) {
            throw ErrorDeSuscripcion::SoloLectura->problema();
        }
    }

    public static function revisar(Request $peticion): void
    {
        $ruta = (string) $peticion->route()?->uri();
        if (! $peticion->isMethodSafe() && ! Str::is(config()->array('suscripcion.siempre_permitidas'), $ruta)) {
            self::exigirQuePuedaGuardar();
        }
    }

    public static function abrir(string $motivo, string $hechoPor): void
    {
        self::anotar(AccionDeSuscripcion::Abrir, self::actual(), $motivo, $hechoPor);
    }

    /** @param  array{plan?: string, estado_suscripcion?: string, mensualidad_cent?: int|null}  $cambios */
    public static function cambiar(array $cambios, string $motivo, string $hechoPor): void
    {
        DB::transaction(function () use ($cambios, $motivo, $hechoPor): void {
            $antes = self::actual();
            $distintos = array_filter($cambios, fn (mixed $valor, string $campo): bool => $antes->{$campo} !== $valor, ARRAY_FILTER_USE_BOTH);
            if ($distintos === []) {
                throw ErrorDeSuscripcion::SinCambios->problema();
            }
            DB::table('empresa')->where('id', Tenancy::actual())->update($distintos);
            self::anotar(AccionDeSuscripcion::Cambiar, self::actual(), $motivo, $hechoPor, [
                'antes' => array_intersect_key((array) $antes, $distintos), 'despues' => $distintos,
            ]);
        });
    }

    /** @param  array<string, mixed>  $detalle */
    private static function anotar(AccionDeSuscripcion $accion, stdClass $empresa, string $motivo, string $hechoPor, array $detalle = []): void
    {
        DB::table('suscripcion_cambio')->insert([
            'tenant_id' => Tenancy::actual(), 'plan' => $empresa->plan, 'estado' => $empresa->estado_suscripcion,
            'mensualidad_cent' => $empresa->mensualidad_cent, 'motivo' => $motivo, 'hecho_por' => $hechoPor,
        ]);
        Bitacora::registrar($accion, 'empresa', Tenancy::actual(), [...$detalle, 'motivo' => $motivo, 'equipo' => $hechoPor]);
    }

    private static function actual(): stdClass
    {
        return DB::table('empresa')->where('id', Tenancy::actual())->lockForUpdate()->firstOrFail(self::CAMPOS);
    }
}
