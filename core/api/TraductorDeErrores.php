<?php

namespace Core\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use WeakMap;

final class TraductorDeErrores
{
    private const array CABECERAS_CONSERVADAS = ['Allow', 'Retry-After'];

    /** @var WeakMap<Throwable, string>|null */
    private static ?WeakMap $referencias = null;

    public static function traducir(Throwable $falla): Problema
    {
        if ($falla instanceof Problema) {
            return $falla;
        }

        $codigo = self::codigo($falla);
        if ($codigo === CodigoDeError::ErrorInterno) {
            return self::internoConReferencia($falla);
        }

        $campos = $falla instanceof ValidationException
            ? array_map(fn (array $mensajes): string => (string) $mensajes[0], $falla->errors())
            : self::campoRepetido($falla);

        return Problema::de($codigo, $campos)->conCabeceras(self::cabeceras($falla));
    }

    public static function referencia(Throwable $falla): string
    {
        self::$referencias ??= new WeakMap;

        return self::$referencias[$falla] ??= implode('-', str_split(strtoupper(bin2hex(random_bytes(4))), 4));
    }

    public static function esEsperada(Throwable $falla): bool
    {
        return match (true) {
            $falla instanceof Problema => true,
            $falla instanceof HttpExceptionInterface, $falla instanceof HttpResponseException => self::codigo($falla) !== CodigoDeError::ErrorInterno,
            default => false,
        };
    }

    public static function registrarSinDatos(Throwable $falla): bool
    {
        $deLaBase = self::fallaDeLaBase($falla);
        if ($deLaBase === null) {
            return true;
        }

        Log::error('Falla de la base de datos', [
            'referencia' => self::referencia($falla),
            'excepcion' => $falla::class,
            'codigo' => self::estadoDePostgres($deLaBase),
            'restriccion' => self::restriccion($deLaBase),
            'consulta' => $deLaBase instanceof QueryException ? $deLaBase->getSql() : null,
            'recorrido' => array_map(
                fn (array $paso): string => ($paso['file'] ?? '').':'.($paso['line'] ?? ''),
                $deLaBase->getTrace(),
            ),
        ]);

        return false;
    }

    private static function codigo(Throwable $falla): CodigoDeError
    {
        return match (true) {
            $falla instanceof ValidationException => CodigoDeError::DatosInvalidos,
            $falla instanceof AuthenticationException => CodigoDeError::NoAutorizado,
            $falla instanceof AuthorizationException => CodigoDeError::SinCapacidad,
            $falla instanceof ModelNotFoundException => CodigoDeError::NoEncontrado,
            $falla instanceof PDOException => self::codigoDePostgres($falla),
            $falla instanceof HttpExceptionInterface => self::codigoDeEstado($falla->getStatusCode()),
            $falla instanceof HttpResponseException => self::codigoDeEstado($falla->getResponse()->getStatusCode()),
            default => CodigoDeError::ErrorInterno,
        };
    }

    private static function codigoDeEstado(int $estado): CodigoDeError
    {
        return match ($estado) {
            400 => CodigoDeError::PeticionMalFormada,
            401 => CodigoDeError::NoAutorizado,
            403 => CodigoDeError::SinCapacidad,
            404 => CodigoDeError::NoEncontrado,
            405 => CodigoDeError::MetodoNoPermitido,
            409 => CodigoDeError::YaExiste,
            413 => CodigoDeError::ContenidoMuyGrande,
            422 => CodigoDeError::DatosInvalidos,
            429 => CodigoDeError::DemasiadosIntentos,
            503 => CodigoDeError::ServicioNoDisponible,
            default => CodigoDeError::ErrorInterno,
        };
    }

    private static function codigoDePostgres(PDOException $falla): CodigoDeError
    {
        $estado = self::estadoDePostgres($falla);

        return match (true) {
            $estado === '23505' => CodigoDeError::YaExiste,
            $estado === '23503' => CodigoDeError::RelacionInvalida,
            $estado === '55P03' => CodigoDeError::OperacionEnCurso,
            preg_match('/^(08|57P0)/', $estado) === 1,
            $estado === 'HY000' && (new LostConnectionDetector)->causedByLostConnection($falla) => CodigoDeError::ServicioNoDisponible,
            default => CodigoDeError::ErrorInterno,
        };
    }

    public static function estadoDePostgres(PDOException $falla): string
    {
        return preg_match('/^SQLSTATE\[(\w{5})]/', $falla->getMessage(), $partes) === 1 ? $partes[1] : '';
    }

    private static function restriccion(PDOException $falla): ?string
    {
        $esDeIntegridad = str_starts_with(self::estadoDePostgres($falla), '23');

        return $esDeIntegridad && preg_match('/constraint "([^"]+)"/', $falla->getMessage(), $partes) === 1 ? $partes[1] : null;
    }

    /** @return array<string, string> */
    private static function campoRepetido(Throwable $falla): array
    {
        if (! $falla instanceof PDOException || self::estadoDePostgres($falla) !== '23505') {
            return [];
        }
        $restriccion = self::restriccion($falla) ?? '';
        $campo = array_find(
            request()->keys(),
            fn (int|string $enviado): bool => str_ends_with($restriccion, "_tenant_id_{$enviado}_key")
                || (str_starts_with($restriccion, 'ux_') && str_ends_with($restriccion, "_$enviado")),
        );

        return $campo === null ? [] : [(string) $campo => 'Ya está en uso. Escribe otro.'];
    }

    private static function fallaDeLaBase(?Throwable $falla): ?PDOException
    {
        while ($falla !== null && ! $falla instanceof PDOException) {
            $falla = $falla->getPrevious();
        }

        return $falla;
    }

    private static function internoConReferencia(Throwable $falla): Problema
    {
        $referencia = self::referencia($falla);
        $codigo = CodigoDeError::ErrorInterno;

        return new Problema(
            $codigo,
            $codigo->estado(),
            $codigo->titulo(),
            "No pudimos completar la operación. Inténtalo de nuevo; si continúa, comunícate con soporte e indica el código $referencia.",
            adicionales: ['referencia' => $referencia],
        );
    }

    /** @return array<string, string> */
    private static function cabeceras(Throwable $falla): array
    {
        $cabeceras = $falla instanceof HttpExceptionInterface ? $falla->getHeaders() : [];

        return array_map(strval(...), array_intersect_key($cabeceras, array_flip(self::CABECERAS_CONSERVADAS)));
    }
}
