<?php

namespace Core\Notify;

use Closure;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final readonly class PorSmtp
{
    private const int PUERTO_CIFRADO = 465;

    /** @param  (Closure(DatosDeConexion): SmtpTransport)|null  $abrir */
    public function __construct(private ?Closure $abrir = null) {}

    public function enviar(DatosDeConexion $conexion, Mensaje $mensaje, string $id): Entrega
    {
        $transporte = $this->abrir === null ? self::abrir($conexion) : ($this->abrir)($conexion);
        try {
            $transporte->start();
        } catch (TransportExceptionInterface $falla) {
            return Entrega::fallida(self::alConectar($falla->getCode()));
        }
        try {
            return Entrega::aceptada($transporte->send(self::correo($conexion, $mensaje, $id))?->getMessageId());
        } catch (TransportExceptionInterface $falla) {
            return Entrega::fallida(self::alEnviar($falla->getCode()));
        } finally {
            $transporte->stop();
        }
    }

    public static function abrir(DatosDeConexion $conexion): EsmtpTransport
    {
        $cifrado = $conexion->puerto === self::PUERTO_CIFRADO;
        $transporte = new EsmtpTransport(config()->string('correo.smtp'), (int) $conexion->puerto, $cifrado);
        $transporte->setUsername((string) $conexion->usuario)->setPassword($conexion->secreto)->setRequireTls(! $cifrado);
        $canal = $transporte->getStream();
        if ($canal instanceof SocketStream) {
            $canal->setTimeout(config()->integer('correo.segundos_por_intento'));
        }

        return $transporte;
    }

    private static function alConectar(int $codigo): MotivoDeFallo
    {
        return in_array($codigo, [530, 534, 535, 538], true) ? MotivoDeFallo::CredencialRechazada : MotivoDeFallo::NoResponde;
    }

    private static function alEnviar(int $codigo): MotivoDeFallo
    {
        return match (true) {
            $codigo >= 400 && $codigo < 500 => MotivoDeFallo::NoResponde,
            $codigo >= 500 => MotivoDeFallo::MensajeRechazado,
            default => MotivoDeFallo::SinConfirmar,
        };
    }

    private static function correo(DatosDeConexion $conexion, Mensaje $mensaje, string $id): Email
    {
        $correo = new Email()
            ->from(new Address($conexion->remitente, $conexion->nombre))
            ->to($mensaje->destino)
            ->subject(Plantilla::asunto($mensaje))
            ->html(Plantilla::html($mensaje, $conexion->nombre))
            ->text(Plantilla::texto($mensaje, $conexion->nombre));
        $correo->getHeaders()->addIdHeader('Message-ID', "$id@".substr((string) strrchr($conexion->remitente, '@'), 1));

        return $correo;
    }
}
