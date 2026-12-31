<?php

namespace Pos\Api\Dispositivos;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Pos\Application\Dispositivos\AdministrarEquipos;

final readonly class RegistroController
{
    public function __construct(private AdministrarEquipos $equipos) {}

    public function __invoke(Request $peticion): JsonResponse
    {
        self::contarIntento((string) $peticion->ip());
        $peticion->validate([
            'codigo_enlace' => ['required', 'string', 'max:40'],
            'nombre' => ['required', 'string', 'max:80'],
            'version_app' => ['nullable', 'string', 'max:40'],
        ]);
        $registrado = $this->equipos->registrar(
            $peticion->string('codigo_enlace')->value(),
            $peticion->string('nombre')->value(),
            $peticion->input('version_app') === null ? null : $peticion->string('version_app')->value(),
        );

        return new JsonResponse([
            'dispositivo_id' => $registrado->dispositivo->id,
            'token' => $registrado->token,
            ...$registrado->dispositivo->only(['modo', 'local_id', 'caja_id']),
            'hora_servidor' => now('UTC')->toIso8601ZuluString('millisecond'),
        ], 201);
    }

    private static function contarIntento(string $ip): void
    {
        $clave = "registro-de-dispositivo:$ip";
        if (RateLimiter::tooManyAttempts($clave, config()->integer('dispositivos.intentos_de_registro'))) {
            throw Problema::de(CodigoDeError::DemasiadosIntentos)->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($clave)]);
        }
        RateLimiter::hit($clave, config()->integer('acceso.minutos_de_bloqueo') * 60);
    }
}
