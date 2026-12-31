<?php

namespace Core\Api;

use Closure;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

final class EvitarRepetidos
{
    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente): Response
    {
        $clave = $peticion->header('Idempotency-Key');
        if (! is_string($clave) || ! Str::isUuid($clave)) {
            throw Problema::de(CodigoDeError::FaltaClaveDeOperacion);
        }

        $huella = self::huella($peticion);
        $nivel = DB::transactionLevel();
        $confirmada = false;
        DB::beginTransaction();
        try {
            if (! self::reservar($clave, $huella)) {
                return self::repetir($clave, $huella);
            }

            $respuesta = $siguiente($peticion);
            if ($respuesta->isSuccessful()) {
                self::guardar($clave, $respuesta);
                DB::commit();
                $confirmada = true;
            }

            return $respuesta;
        } finally {
            if (! $confirmada) {
                DB::rollBack($nivel);
            }
        }
    }

    private static function reservar(string $clave, string $huella): bool
    {
        $esperaNormal = DB::scalar("select current_setting('lock_timeout')");
        self::limitarEspera(config()->integer('api.espera_de_repetidos_ms').'ms');
        $reservadas = OperacionEnLinea::query()->insertOrIgnore([
            'tenant_id' => Tenancy::actual(), 'clave' => $clave, 'huella' => $huella,
            'usuario_id' => PersonaActual::id(),
        ]);
        self::limitarEspera($esperaNormal);

        return $reservadas === 1;
    }

    private static function limitarEspera(string $espera): void
    {
        DB::select("select set_config('lock_timeout', ?, true)", [$espera]);
    }

    private static function repetir(string $clave, string $huella): Response
    {
        $operacion = OperacionEnLinea::query()->where('clave', $clave)->firstOrFail();
        if ($operacion->huella !== $huella) {
            throw Problema::de(CodigoDeError::ClaveReutilizada);
        }
        if ($operacion->respuesta_borrada_en !== null) {
            throw Problema::de(CodigoDeError::ClaveVencida);
        }

        return $operacion->respuesta === null
            ? response()->noContent($operacion->estado_http)
            : response($operacion->respuesta, $operacion->estado_http, ['Content-Type' => 'application/json']);
    }

    private static function guardar(string $clave, Response $respuesta): void
    {
        $contenido = $respuesta->getContent();
        $esJson = $respuesta->headers->get('Content-Type') === 'application/json';
        if ($contenido === false || ($contenido !== '' && ! $esJson)) {
            throw new LogicException('Una operación protegida contra repetidos solo puede responder JSON o sin contenido.');
        }

        OperacionEnLinea::query()->where('clave', $clave)->update([
            'estado_http' => $respuesta->getStatusCode(),
            'respuesta' => $contenido === '' ? null : $contenido,
        ]);
    }

    private static function huella(Request $peticion): string
    {
        $partes = [
            $peticion->getMethod(),
            $peticion->getPathInfo(),
            (string) $peticion->getQueryString(),
            (string) PersonaActual::id(),
            $peticion->getContent(),
            ...self::formulario($peticion),
        ];

        return hash('sha256', implode('', array_map(fn (string $parte): string => strlen($parte).":$parte", $partes)));
    }

    /** @return list<string> */
    private static function formulario(Request $peticion): array
    {
        if ($peticion->isJson()) {
            return [];
        }

        $partes = [json_encode($peticion->request->all(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)];
        foreach (Arr::dot($peticion->allFiles()) as $campo => $archivo) {
            if ($archivo instanceof UploadedFile) {
                $partes[] = $campo;
                $partes[] = (string) hash_file('sha256', $archivo->getPathname());
            }
        }

        return $partes;
    }
}
