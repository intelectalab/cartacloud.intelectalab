<?php

namespace Pos\Api\Canales;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use Pos\Application\Canales\DireccionPublica;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Permisos\Local;
use Symfony\Component\HttpFoundation\Response;

final class AbrirDireccion
{
    public const string DE_UN_ENLACE = self::class.':enlace';

    public const string DE_UN_SEGUIMIENTO = self::class.':seguimiento';

    private const array SIN_SERVICIO = ['suspendida', 'baja'];

    private const string ATRIBUTO = 'enlace_publico';

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $modo): Response
    {
        $ip = (string) $peticion->ip();
        $errados = "canales:errados:$ip";
        self::exigirCupo($errados, 'canales.enlaces_errados_por_minuto');
        $lee = $peticion->isMethodSafe();
        $clave = ($lee ? 'canales:lee:' : 'canales:envia:').$ip;
        self::exigirCupo($clave, $lee ? 'canales.lecturas_por_minuto' : 'canales.envios_por_minuto');
        RateLimiter::hit($clave);

        $direccion = $peticion->route($modo === 'enlace' ? 'codigo' : 'seguimiento');
        $empresaId = is_string($direccion) ? DireccionPublica::empresaDe($direccion) : null;
        if ($empresaId === null || ! self::abrir($peticion, $empresaId, $modo, (string) $direccion)) {
            self::errar($errados);
        }

        $respuesta = $siguiente($peticion);
        if ($respuesta->getStatusCode() === Response::HTTP_NOT_FOUND) {
            RateLimiter::hit($errados);
        }
        $respuesta->headers->set('Cache-Control', 'no-store');

        return $respuesta;
    }

    public static function enlace(Request $peticion): EnlacePublico
    {
        $enlace = $peticion->attributes->get(self::ATRIBUTO);

        return $enlace instanceof EnlacePublico ? $enlace : throw new LogicException('La ruta no abre un enlace público.');
    }

    private static function abrir(Request $peticion, int $empresaId, string $modo, string $direccion): bool
    {
        Tenancy::fijar($empresaId);
        $empresa = Empresa::query()->find($empresaId);
        if ($empresa === null || in_array($empresa->estado_suscripcion, self::SIN_SERVICIO, true)) {
            return false;
        }
        if ($modo !== 'enlace') {
            return true;
        }
        $enlace = EnlacePublico::query()->where('codigo', $direccion)->whereNull('retirado_en')->first();
        if ($enlace === null || ! self::sigueEnUso($enlace)) {
            return false;
        }
        $peticion->attributes->set(self::ATRIBUTO, $enlace);

        return true;
    }

    private static function sigueEnUso(EnlacePublico $enlace): bool
    {
        $abierto = Local::query()->whereKey($enlace->local_id)->where('activo', true)->where('carta_publica', true)->exists();
        $mesa = $enlace->mesa_id === null || Mesa::query()->whereKey($enlace->mesa_id)->where('activa', true)
            ->whereIn('ambiente_id', Ambiente::query()->select('id')->where('activo', true))->exists();

        return $abierto && $mesa;
    }

    private static function exigirCupo(string $clave, string $ajuste): void
    {
        if (RateLimiter::tooManyAttempts($clave, config()->integer($ajuste))) {
            throw Problema::de(CodigoDeError::DemasiadosIntentos)->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($clave)]);
        }
    }

    private static function errar(string $clave): never
    {
        RateLimiter::hit($clave);
        throw Problema::de(CodigoDeError::NoEncontrado);
    }
}
