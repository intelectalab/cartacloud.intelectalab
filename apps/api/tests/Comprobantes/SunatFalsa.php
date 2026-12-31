<?php

namespace Tests\Comprobantes;

use Core\Sunat\Envio\ClaveSol;
use Core\Sunat\Envio\FalloDeEnvio;
use Core\Sunat\Envio\MotivoDeFallo;
use Core\Sunat\Envio\ServicioDeSunat;
use Core\Sunat\Firma\DocumentoFirmado;
use Tests\Sunat\Papeles;

final class SunatFalsa implements ServicioDeSunat
{
    /** @var list<array{string, string}> */
    public array $recibidos = [];

    /** @var list<FalloDeEnvio|array{string, list<string>}|null> */
    public array $respuestas = [];

    public bool $guardaCopia = false;

    /** @var array<string, string> */
    private array $tickets = [];

    public static function encender(): self
    {
        $sunat = new self;
        config()->set('sunat.ambiente', 'pruebas');
        app()->instance(ServicioDeSunat::class, $sunat);

        return $sunat;
    }

    public function enviar(DocumentoFirmado $documento, ClaveSol $clave): string
    {
        $this->recibidos[] = [$documento->archivo, $documento->xml];

        return $this->responder(self::numero($documento->archivo));
    }

    public function enviarResumen(DocumentoFirmado $documento, ClaveSol $clave): string
    {
        $this->recibidos[] = [$documento->archivo, $documento->xml];
        if (($this->respuestas[0] ?? null) instanceof FalloDeEnvio) {
            throw array_shift($this->respuestas);
        }
        $ticket = 'T'.(count($this->tickets) + 1);
        $this->tickets[$ticket] = $documento->archivo;

        return $ticket;
    }

    public function consultarTicket(string $ticket, ClaveSol $clave): ?string
    {
        if ($this->respuestas !== [] && $this->respuestas[0] === null) {
            array_shift($this->respuestas);

            return null;
        }

        return $this->responder((string) preg_replace('/\A\d{11}-/', '', $this->tickets[$ticket]));
    }

    public function buscarConstancia(string $tipo, string $serie, int $correlativo, ClaveSol $clave): ?string
    {
        return $this->guardaCopia ? Papeles::constancia("$serie-$correlativo") : null;
    }

    public function comprobarClave(ClaveSol $clave): void
    {
        if (($this->respuestas[0] ?? null) instanceof FalloDeEnvio) {
            throw array_shift($this->respuestas);
        }
    }

    /** @return list<string> */
    public function archivos(): array
    {
        return array_column($this->recibidos, 0);
    }

    public static function fallo(MotivoDeFallo $motivo, ?string $codigo = null, string $mensaje = ''): FalloDeEnvio
    {
        return new FalloDeEnvio($motivo, $codigo, $mensaje);
    }

    private function responder(string $numero): string
    {
        $respuesta = array_shift($this->respuestas);
        if ($respuesta instanceof FalloDeEnvio) {
            throw $respuesta;
        }

        return $respuesta === null ? Papeles::constancia($numero) : Papeles::constancia($numero, $respuesta[0], 'Respuesta de prueba', $respuesta[1]);
    }

    private static function numero(string $archivo): string
    {
        return implode('-', array_slice(explode('-', $archivo), 2));
    }
}
