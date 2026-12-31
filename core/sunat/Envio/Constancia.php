<?php

namespace Core\Sunat\Envio;

use Core\Sunat\Xml\Hoja;
use DOMDocument;
use DOMXPath;

final readonly class Constancia
{
    /** @param  list<string>  $observaciones */
    private function __construct(
        public ResultadoDeConstancia $resultado,
        public string $codigo,
        public string $mensaje,
        public array $observaciones,
        public string $documento,
        public string $xml,
    ) {}

    public static function leer(string $paquete): self
    {
        $xml = Paquete::abrir($paquete) ?? throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida);
        $buscador = self::buscador($xml) ?? throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida);
        $texto = fn (string $ruta): string => trim((string) $buscador->evaluate("string($ruta)"));
        $codigo = $texto('//cac:DocumentResponse/cac:Response/cbc:ResponseCode');
        if (preg_match('/\A\d{1,5}\z/', $codigo) !== 1) {
            throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida);
        }
        $observaciones = [];
        foreach ($buscador->query('/*/cbc:Note') ?: [] as $nota) {
            $observaciones[] = trim((string) $nota->nodeValue);
        }
        $observaciones = array_values(array_filter($observaciones, fn (string $nota): bool => $nota !== ''));

        return new self(
            match (true) {
                (int) $codigo !== 0 && (int) $codigo < 4000 => ResultadoDeConstancia::Rechazado,
                (int) $codigo >= 4000 || $observaciones !== [] => ResultadoDeConstancia::Observado,
                default => ResultadoDeConstancia::Aceptado,
            },
            $codigo,
            $texto('//cac:DocumentResponse/cac:Response/cbc:Description'),
            $observaciones,
            $texto('//cac:DocumentResponse/cac:DocumentReference/cbc:ID') ?: $texto('//cac:DocumentResponse/cac:Response/cbc:ReferenceID'),
            $xml,
        );
    }

    private static function buscador(string $xml): ?DOMXPath
    {
        $documento = LectorDeXml::leer($xml);
        if (! $documento instanceof DOMDocument || $documento->documentElement?->localName !== 'ApplicationResponse') {
            return null;
        }
        $buscador = new DOMXPath($documento);
        $buscador->registerNamespace('cac', Hoja::ESPACIOS['cac']);
        $buscador->registerNamespace('cbc', Hoja::ESPACIOS['cbc']);

        return $buscador;
    }
}
