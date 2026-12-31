<?php

namespace Core\Notify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\Address;

final class PorApi
{
    private const array MOTIVOS = [
        'unauthenticated' => MotivoDeFallo::CredencialRechazada,
        'forbidden' => MotivoDeFallo::SinPermiso,
        'account_not_active' => MotivoDeFallo::CuentaInactiva,
        'account_under_review' => MotivoDeFallo::CuentaInactiva,
        'account_not_activated' => MotivoDeFallo::CuentaInactiva,
        'account_verification_required' => MotivoDeFallo::CuentaInactiva,
        'plan_not_active' => MotivoDeFallo::CuentaInactiva,
        'sender_invalid' => MotivoDeFallo::RemitenteSinVerificar,
        'sender_not_allowed' => MotivoDeFallo::RemitenteSinVerificar,
        'sender_not_verified' => MotivoDeFallo::RemitenteSinVerificar,
        'domain_not_verified' => MotivoDeFallo::RemitenteSinVerificar,
        'daily_send_limit_reached' => MotivoDeFallo::LimiteAlcanzado,
        'plan_limit_reached' => MotivoDeFallo::LimiteAlcanzado,
        'recipient_not_allowed_on_plan' => MotivoDeFallo::DestinoRechazado,
        'rate_limited' => MotivoDeFallo::NoResponde,
        'api_unavailable' => MotivoDeFallo::NoResponde,
        'idempotency_key_unconfirmed' => MotivoDeFallo::NoResponde,
        'idempotency_key_in_progress' => MotivoDeFallo::SinConfirmar,
        'idempotency_key_reused' => MotivoDeFallo::SinConfirmar,
        'api_outcome_unknown' => MotivoDeFallo::SinConfirmar,
    ];

    public function enviar(DatosDeConexion $conexion, Mensaje $mensaje, string $id): Entrega
    {
        try {
            $respuesta = Http::withHeaders(['X-Auth-Token' => $conexion->secreto, 'Idempotency-Key' => $id])
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(config()->integer('correo.segundos_de_conexion'))
                ->timeout(config()->integer('correo.segundos_por_intento'))
                ->post(config()->string('correo.api'), self::cuerpo($conexion, $mensaje));
        } catch (ConnectionException) {
            return Entrega::fallida(MotivoDeFallo::SinConfirmar);
        }

        return $respuesta->successful() ? Entrega::aceptada(self::texto($respuesta, 'data.TransactionId')) : Entrega::fallida(self::motivo($respuesta));
    }

    private static function motivo(Response $respuesta): MotivoDeFallo
    {
        return self::MOTIVOS[self::texto($respuesta, 'code') ?? ''] ?? match (true) {
            $respuesta->status() === 401 => MotivoDeFallo::CredencialRechazada,
            $respuesta->status() === 403 => MotivoDeFallo::SinPermiso,
            $respuesta->status() === 429 => MotivoDeFallo::NoResponde,
            $respuesta->serverError() => MotivoDeFallo::SinConfirmar,
            default => MotivoDeFallo::MensajeRechazado,
        };
    }

    private static function texto(Response $respuesta, string $campo): ?string
    {
        $valor = $respuesta->json($campo);

        return is_string($valor) ? $valor : null;
    }

    /** @return array<string, mixed> */
    private static function cuerpo(DatosDeConexion $conexion, Mensaje $mensaje): array
    {
        return [
            'Recipients' => ['To' => [$mensaje->destino]],
            'Content' => [
                'From' => new Address($conexion->remitente, $conexion->nombre)->toString(),
                'Subject' => Plantilla::asunto($mensaje),
                'Body' => [
                    ['ContentType' => 'Html', 'Content' => Plantilla::html($mensaje, $conexion->nombre), 'Charset' => 'utf-8'],
                    ['ContentType' => 'PlainText', 'Content' => Plantilla::texto($mensaje, $conexion->nombre), 'Charset' => 'utf-8'],
                ],
            ],
            'Options' => ['TrackOpens' => false, 'TrackClicks' => false],
        ];
    }
}
