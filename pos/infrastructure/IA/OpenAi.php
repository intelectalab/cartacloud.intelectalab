<?php

namespace Pos\Infrastructure\IA;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Pos\Domain\IA\PeticionAnonima;
use Pos\Domain\IA\Uso;
use Throwable;

final class OpenAi implements Proveedor
{
    private const string DIRECCION = 'https://api.openai.com/v1/responses';

    private const array SIN_SALDO = [
        'credit_balance_exhausted', 'insufficient_quota', 'organization_spend_limit_exceeded', 'project_spend_limit_exceeded',
        'api_key_spend_limit_exceeded', 'organization_usage_limit_exceeded',
    ];

    public function nombre(): string
    {
        return 'openai';
    }

    public function responder(PeticionAnonima $peticion, Clave $clave, ModeloDeIa $modelo, int $segundos): RespuestaDelProveedor
    {
        try {
            $respuesta = Http::withToken($clave->revelar())
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(min($segundos, config()->integer('ia.segundos_de_conexion')))
                ->timeout($segundos)
                ->post(self::DIRECCION, [
                    'model' => $modelo->modelo,
                    'instructions' => $peticion->instrucciones,
                    'input' => $peticion->texto,
                    'text' => ['format' => ['type' => 'json_schema', 'name' => 'respuesta', 'strict' => true, 'schema' => $peticion->esquema->definicion]],
                    'reasoning' => ['effort' => $modelo->razonamiento],
                    'max_output_tokens' => $peticion->maximoDeSalida,
                    'store' => false,
                    'prompt_cache_options' => ['mode' => 'explicit'],
                ]);
        } catch (ConnectionException $falla) {
            $motivo = str_contains($falla->getMessage(), 'cURL error 28') ? MotivoDeFallo::Tiempo : MotivoDeFallo::SinConexion;
            throw new FalloDelProveedor($motivo);
        }

        return $respuesta->status() === 200
            ? self::leer($respuesta)
            : throw new FalloDelProveedor(self::motivo($respuesta), self::espera($respuesta));
    }

    private static function leer(Response $respuesta): RespuestaDelProveedor
    {
        $cuerpo = $respuesta->json();
        $entrada = data_get($cuerpo, 'usage.input_tokens');
        $salida = data_get($cuerpo, 'usage.output_tokens');
        $estado = data_get($cuerpo, 'status');
        if (! is_int($entrada) || ! is_int($salida) || ! in_array($estado, ['completed', 'incomplete'], true)) {
            throw new FalloDelProveedor(MotivoDeFallo::RespuestaInvalida);
        }

        $uso = new Uso($entrada, $salida);
        if ($estado === 'incomplete') {
            return new RespuestaDelProveedor(null, $uso, MotivoDeFallo::Incompleta);
        }

        $partes = collect((array) data_get($cuerpo, 'output'))->where('type', 'message')->flatMap(fn (array $mensaje): array => (array) ($mensaje['content'] ?? []));

        return $partes->contains('type', 'refusal')
            ? new RespuestaDelProveedor(null, $uso, MotivoDeFallo::Negativa)
            : new RespuestaDelProveedor($partes->where('type', 'output_text')->pluck('text')->implode(''), $uso);
    }

    private static function motivo(Response $respuesta): MotivoDeFallo
    {
        $estado = $respuesta->status();

        return match (true) {
            $estado === 401, $estado === 403 => MotivoDeFallo::ClaveRechazada,
            $estado === 404 => MotivoDeFallo::ModeloNoDisponible,
            $estado === 429 => in_array($respuesta->json('error.code'), self::SIN_SALDO, true) ? MotivoDeFallo::SinSaldo : MotivoDeFallo::DemasiadasPeticiones,
            $estado >= 500 => MotivoDeFallo::NoDisponible,
            default => MotivoDeFallo::PeticionRechazada,
        };
    }

    private static function espera(Response $respuesta): ?int
    {
        $milisegundos = $respuesta->header('retry-after-ms');
        $espera = $respuesta->header('Retry-After');
        if (ctype_digit($milisegundos)) {
            return (int) $milisegundos;
        }
        if ($espera === '' || ctype_digit($espera)) {
            return $espera === '' ? null : (int) $espera * 1000;
        }

        try {
            return max(0, (int) now()->diffInMilliseconds(Carbon::parse($espera)));
        } catch (Throwable) {
            return null;
        }
    }
}
