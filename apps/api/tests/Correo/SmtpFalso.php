<?php

namespace Tests\Correo;

use Core\Notify\PorSmtp;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mime\RawMessage;

final class SmtpFalso extends SmtpTransport
{
    /** @var list<RawMessage> */
    public array $recibidos = [];

    public ?int $fallaAlConectar = null;

    public ?int $fallaAlEnviar = null;

    public static function instalar(): self
    {
        $falso = new self;
        app()->bind(PorSmtp::class, fn () => new PorSmtp(fn () => $falso));

        return $falso;
    }

    public function start(): void
    {
        if ($this->fallaAlConectar !== null) {
            throw new TransportException('no', $this->fallaAlConectar);
        }
    }

    public function stop(): void {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->recibidos[] = $message;
        if ($this->fallaAlEnviar !== null) {
            throw new TransportException('no', $this->fallaAlEnviar);
        }

        return null;
    }
}
