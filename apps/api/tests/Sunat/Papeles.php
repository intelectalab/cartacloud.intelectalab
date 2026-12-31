<?php

namespace Tests\Sunat;

use Core\Sunat\Documentos\Documento;
use Core\Sunat\Documentos\DocumentoDeVenta;
use Core\Sunat\Documentos\Emisor;
use Core\Sunat\Documentos\Linea;
use Core\Sunat\Documentos\Modificacion;
use Core\Sunat\Documentos\Receptor;
use Core\Sunat\Documentos\Totales;
use Core\Sunat\Envio\ClaveSol;
use Core\Sunat\Envio\Paquete;
use Core\Sunat\Firma\Certificado;
use Core\Sunat\Firma\DocumentoFirmado;
use Core\Sunat\Firma\Firmador;
use Core\Sunat\Xml\ConstructorDeXml;
use Core\Sunat\Xml\Hoja;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMXPath;
use RuntimeException;

final class Papeles
{
    public const string RUC = '20100066603';

    public const string CONTRASENA = 'solo-para-pruebas';

    /** @var array<string, string> */
    private static array $guardados = [];

    public static function pfx(string $ruc = self::RUC, int $dias = 30): string
    {
        return self::$guardados["$ruc-$dias"] ??= self::generar($ruc, $dias);
    }

    public static function certificado(): Certificado
    {
        return Certificado::abrir(self::pfx(), self::CONTRASENA);
    }

    public static function emisor(): Emisor
    {
        return new Emisor(self::RUC, 'Pollería & Brasas "El Buen Sabor" S.A.C.', 'El Buen Sabor', 'Av. Arequipa 123, Lince', '150116', '0000');
    }

    public static function clave(): ClaveSol
    {
        return new ClaveSol(self::RUC, 'PRUEBA01', 'no<es>real&');
    }

    /** @param  array<string, mixed>  $caso */
    public static function deCaso(array $caso, string $tipo = '03', ?Modificacion $modificacion = null): DocumentoDeVenta
    {
        $entrada = $caso['entrada'];
        $totales = $caso['esperado']['totales'];
        $lineas = [];
        foreach ($entrada['lineas'] as $i => $linea) {
            $calculada = $caso['esperado']['lineas'][$i];
            $lineas[] = new Linea("Plato $i <con> ají & limón", $linea['cantidad_mil'], 'NIU', $calculada['valor_venta_cent'], $calculada['igv_cent'],
                $linea['tasa_bp'], $linea['afectacion_igv'], $i === 0 ? $entrada['bolsas'] : 0);
        }
        $deFactura = $tipo === '01' || $modificacion?->tipo === '01';

        return new DocumentoDeVenta(self::emisor(), $tipo, $modificacion === null ? ($deFactura ? 'F001' : 'B001') : ($deFactura ? 'FC01' : 'BC01'), 7,
            new DateTimeImmutable('2026-12-31T23:50:00', new DateTimeZone('America/Lima')),
            $deFactura ? new Receptor('6', '20131312955', 'Cliente S.A.', 'Jr. Uno 1') : null, $lineas, new Totales(
                $totales['total_gravado_cent'], $totales['total_exonerado_cent'], $totales['total_inafecto_cent'], $totales['total_igv_cent'],
                $totales['total_icbper_cent'], $totales['total_recargo_cent'], $totales['importe_total_cent'],
            ), $modificacion);
    }

    public static function firmar(Documento $documento): DocumentoFirmado
    {
        return new Firmador()->firmar(new ConstructorDeXml()->construir($documento), $documento->archivo(), self::certificado());
    }

    public static function buscador(string $xml): DOMXPath
    {
        $documento = new DOMDocument;
        $documento->loadXML($xml);
        $buscador = new DOMXPath($documento);
        foreach (Hoja::ESPACIOS as $prefijo => $espacio) {
            $buscador->registerNamespace($prefijo, $espacio);
        }

        return $buscador;
    }

    /** @param  list<string>  $notas */
    public static function constancia(string $numero, string $codigo = '0', string $mensaje = 'Ha sido aceptada', array $notas = []): string
    {
        $observaciones = implode('', array_map(fn (string $nota): string => "<cbc:Note>$nota</cbc:Note>", $notas));

        return Paquete::cerrar("R-$numero", <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <ar:ApplicationResponse xmlns:ar="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">$observaciones<cac:DocumentResponse><cac:Response><cbc:ReferenceID>$numero</cbc:ReferenceID><cbc:ResponseCode>$codigo</cbc:ResponseCode><cbc:Description>$mensaje</cbc:Description></cac:Response><cac:DocumentReference><cbc:ID>$numero</cbc:ID></cac:DocumentReference></cac:DocumentResponse></ar:ApplicationResponse>
            XML);
    }

    /** @param  array<string, string>  $datos */
    public static function respuesta(string $metodo, array $datos): string
    {
        $contenido = implode('', array_map(fn (string $texto, string $nombre): string => "<$nombre>$texto</$nombre>", $datos, array_keys($datos)));

        return "<soap:Envelope xmlns:soap=\"http://schemas.xmlsoap.org/soap/envelope/\"><soap:Body><r:{$metodo}Response xmlns:r=\"http://service.sunat.gob.pe\">$contenido</r:{$metodo}Response></soap:Body></soap:Envelope>";
    }

    public static function falla(string $codigo, string $mensaje): string
    {
        return "<soap:Envelope xmlns:soap=\"http://schemas.xmlsoap.org/soap/envelope/\"><soap:Body><soap:Fault><faultcode>soap:Client.$codigo</faultcode><faultstring>$mensaje</faultstring></soap:Fault></soap:Body></soap:Envelope>";
    }

    private static function generar(string $ruc, int $dias): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cnf') ?: throw new RuntimeException('Sin carpeta temporal.');
        file_put_contents($ruta, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nbasicConstraints=CA:FALSE\n");
        $opciones = ['config' => $ruta, 'private_key_bits' => 2048, 'digest_alg' => 'sha256', 'x509_extensions' => 'v3'];
        try {
            $clave = openssl_pkey_new($opciones) ?: throw new RuntimeException('No se generó la clave de prueba.');
            $pedido = openssl_csr_new(['commonName' => "PRUEBA $ruc", 'organizationName' => 'Certificado autofirmado de prueba'], $clave, $opciones);
            $certificado = openssl_csr_sign($pedido, null, $clave, $dias, $opciones) ?: throw new RuntimeException('No se generó el certificado de prueba.');
            openssl_pkcs12_export($certificado, $pfx, $clave, self::CONTRASENA);

            return $pfx;
        } finally {
            unlink($ruta);
        }
    }
}
