<?php

namespace Pos\Api\Sitio;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Pos\Application\Avisos\AvisosPorCorreo;
use Pos\Infrastructure\Sitio\Prospectos;

final class ProspectosController
{
    private const string TRAMPA = 'sitio_web';

    private const int UNA_HORA = 3600;

    public function __invoke(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'telefono' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9]{9,15}$/'],
            'correo' => ['nullable', 'string', 'email', 'max:200'],
            'local_nombre' => ['nullable', 'string', 'max:120'],
            'locales' => ['nullable', 'string', 'in:1,2-4,5+,aun_no'],
            'tipo_negocio' => ['nullable', 'string', 'max:60'],
            'sistema_actual' => ['nullable', 'string', 'max:60'],
            'plan_interes' => ['nullable', 'string', 'max:60'],
            'mensaje' => ['nullable', 'string', 'max:2000'],
            'origen' => ['required', 'string', 'max:60'],
            'pagina_origen' => ['nullable', 'string', 'max:200'],
            'consentimiento_contacto' => ['required', 'accepted'],
            'consentimiento_marketing' => ['sometimes', 'boolean'],
            self::TRAMPA => ['nullable', 'string', 'max:200'],
        ]);
        self::contarEnvio((string) $peticion->ip());
        if (blank($datos[self::TRAMPA] ?? null)) {
            Prospectos::guardar([...Arr::except($datos, self::TRAMPA), 'consentimiento_contacto' => true]);
            AvisosPorCorreo::nuevoInteresado($datos['nombre'], $datos['local_nombre'] ?? null);
        }

        return new JsonResponse(['recibido' => true], 202);
    }

    private static function contarEnvio(string $ip): void
    {
        $clave = "prospectos:$ip";
        if (RateLimiter::tooManyAttempts($clave, config()->integer('sitio.envios_por_hora'))) {
            throw Problema::de(CodigoDeError::DemasiadosIntentos)->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($clave)]);
        }
        RateLimiter::hit($clave, self::UNA_HORA);
    }
}
