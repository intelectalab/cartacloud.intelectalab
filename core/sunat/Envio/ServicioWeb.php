<?php

namespace Core\Sunat\Envio;

use Core\Sunat\Firma\DocumentoFirmado;
use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use LogicException;

final readonly class ServicioWeb implements ServicioDeSunat
{
    private const string TICKET_DE_PRUEBA = '1';

    private const string EN_PROCESO = '98';

    public function __construct(
        private string $direccion,
        private ?string $direccionDeConsulta,
        private int $segundosDeConexion,
        private int $segundosEnTotal,
    ) {
        foreach ([$direccion, $direccionDeConsulta ?? $direccion] as $destino) {
            if (! str_starts_with($destino, 'https://')) {
                throw new LogicException('El servicio de SUNAT solo se usa por https.');
            }
        }
    }

    public function enviar(DocumentoFirmado $documento, ClaveSol $clave): string
    {
        return self::contenido($this->llamar($this->direccion, 'sendBill', self::adjunto($documento), $clave), 'applicationResponse')
            ?? throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida);
    }

    public function enviarResumen(DocumentoFirmado $documento, ClaveSol $clave): string
    {
        $ticket = self::texto($this->llamar($this->direccion, 'sendSummary', self::adjunto($documento), $clave), 'ticket');

        return preg_match('/\A[\w-]{1,60}\z/', $ticket) === 1 ? $ticket : throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida);
    }

    public function consultarTicket(string $ticket, ClaveSol $clave): ?string
    {
        $respuesta = $this->llamar($this->direccion, 'getStatus', ['ticket' => $ticket], $clave);
        $estado = self::texto($respuesta, 'statusCode');
        if ($estado === self::EN_PROCESO) {
            return null;
        }
        $contenido = self::contenido($respuesta, 'content');
        if ($contenido !== null) {
            return $contenido;
        }
        $codigo = ctype_digit($estado) ? (int) $estado : 0;
        throw new FalloDeEnvio($codigo >= 100 ? MotivoDeFallo::deCodigo($codigo) : MotivoDeFallo::RespuestaInvalida, $estado === '' ? null : $estado);
    }

    public function buscarConstancia(string $tipo, string $serie, int $correlativo, ClaveSol $clave): ?string
    {
        if ($this->direccionDeConsulta === null) {
            return null;
        }

        return self::contenido($this->llamar($this->direccionDeConsulta, 'getStatusCdr', [
            'rucComprobante' => $clave->ruc, 'tipoComprobante' => $tipo, 'serieComprobante' => $serie, 'numeroComprobante' => (string) $correlativo,
        ], $clave), 'content');
    }

    public function comprobarClave(ClaveSol $clave): void
    {
        try {
            $this->consultarTicket(self::TICKET_DE_PRUEBA, $clave);
        } catch (FalloDeEnvio $fallo) {
            if ($fallo->motivo !== MotivoDeFallo::TicketDesconocido) {
                throw $fallo;
            }
        }
    }

    /** @param  array<string, string>  $datos */
    private function llamar(string $direccion, string $metodo, array $datos, ClaveSol $clave): DOMDocument
    {
        try {
            $respuesta = Http::withHeaders(['SOAPAction' => "urn:$metodo", 'Accept' => 'text/xml'])
                ->withoutRedirecting()
                ->connectTimeout($this->segundosDeConexion)
                ->timeout($this->segundosEnTotal)
                ->withBody(SobreSoap::armar($metodo, $datos, $clave), 'text/xml; charset=utf-8')
                ->post($direccion);
        } catch (ConnectionException $falla) {
            throw new FalloDeEnvio(str_contains($falla->getMessage(), 'cURL error 28') ? MotivoDeFallo::Tiempo : MotivoDeFallo::SinConexion);
        }
        $documento = LectorDeXml::leer($respuesta->body());
        if ($documento !== null && $documento->getElementsByTagNameNS('*', 'Fault')->length > 0) {
            throw self::fallo($documento);
        }
        if (in_array($respuesta->status(), [401, 403], true)) {
            throw new FalloDeEnvio(MotivoDeFallo::Credenciales, (string) $respuesta->status());
        }
        if (! $respuesta->successful()) {
            throw new FalloDeEnvio(MotivoDeFallo::NoDisponible, (string) $respuesta->status());
        }

        return $documento ?? throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida);
    }

    private static function fallo(DOMDocument $documento): FalloDeEnvio
    {
        $origen = self::texto($documento, 'faultcode');
        $texto = self::texto($documento, 'faultstring');
        $detalle = self::texto($documento, 'message');
        $codigo = match (true) {
            preg_match('/(\d{3,4})\s*\z/', $origen, $partes) === 1, preg_match('/\A\s*(\d{3,4})\b/', $texto, $partes) === 1 => $partes[1],
            default => null,
        };

        return new FalloDeEnvio(
            $codigo === null ? MotivoDeFallo::NoDisponible : MotivoDeFallo::deCodigo((int) $codigo),
            $codigo,
            mb_substr($detalle !== '' ? $detalle : $texto, 0, 500),
        );
    }

    /** @return array<string, string> */
    private static function adjunto(DocumentoFirmado $documento): array
    {
        return ['fileName' => "$documento->archivo.zip", 'contentFile' => base64_encode(Paquete::cerrar($documento->archivo, $documento->xml))];
    }

    private static function texto(DOMDocument $documento, string $nombre): string
    {
        return trim($documento->getElementsByTagNameNS('*', $nombre)->item(0)->textContent ?? '');
    }

    private static function contenido(DOMDocument $documento, string $nombre): ?string
    {
        $contenido = base64_decode(self::texto($documento, $nombre), true);

        return $contenido === false || $contenido === '' ? null : $contenido;
    }
}
