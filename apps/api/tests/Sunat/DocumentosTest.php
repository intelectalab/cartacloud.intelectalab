<?php

use Core\Sunat\Documentos\ComunicacionDeBaja;
use Core\Sunat\Documentos\DocumentoDeVenta;
use Core\Sunat\Documentos\DocumentoInvalido;
use Core\Sunat\Documentos\LineaDeBaja;
use Core\Sunat\Documentos\LineaDeResumen;
use Core\Sunat\Documentos\Modificacion;
use Core\Sunat\Documentos\Receptor;
use Core\Sunat\Documentos\ResumenDiario;
use Core\Sunat\Documentos\Ruc;
use Core\Sunat\Documentos\Totales;
use Core\Sunat\Firma\Certificado;
use Core\Sunat\Firma\CertificadoInvalido;
use Core\Sunat\Xml\Esquemas;
use Core\Sunat\Xml\Importe;
use Core\Sunat\Xml\MontoEnLetras;
use Tests\Sunat\Papeles;

function casosParaXml(): array
{
    $ruta = dirname(__DIR__, 4).'/packages/casos-calculo/casos-calculo.json';
    $casos = json_decode(file_get_contents($ruta), true, flags: JSON_THROW_ON_ERROR)['casos'];

    return array_map(fn (array $caso) => [$caso], array_column(array_filter($casos, fn (array $caso) => $caso['operacion'] === 'comprobante' && isset($caso['esperado'])), null, 'id'));
}

function motivoDelDocumento(Closure $armar): string
{
    try {
        $armar();
    } catch (DocumentoInvalido $error) {
        return $error->motivo->value;
    }

    return 'se armó';
}

function centimosDe(DOMXPath $buscador, string $ruta): int
{
    return (int) str_replace('.', '', $buscador->evaluate("string($ruta)") ?: '0.00');
}

it('el XML lleva los mismos céntimos que los casos de cálculo', function (array $caso) {
    $esperado = $caso['esperado']['totales'];
    if (array_any($caso['esperado']['lineas'], fn (array $linea) => $linea['valor_venta_cent'] === 0)) {
        expect(motivoDelDocumento(fn () => Papeles::deCaso($caso)))->toBe('linea_sin_importe');

        return;
    }
    $modificada = new Modificacion('03', 'B001-7', '01', 'Error en el pedido');
    foreach ([['03', null], ['01', null], ['07', $modificada]] as [$tipo, $modificacion]) {
        $xml = Papeles::firmar(Papeles::deCaso($caso, $tipo, $modificacion))->xml;
        $x = Papeles::buscador($xml);
        $tributo = fn (string $codigo, string $dato) => centimosDe($x, "/*/cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory/cac:TaxScheme/cbc:ID='$codigo']/cbc:$dato");
        expect(Esquemas::errores($xml))->toBe([])
            ->and([
                'total_gravado_cent' => $tributo('1000', 'TaxableAmount'), 'total_exonerado_cent' => $tributo('9997', 'TaxableAmount'),
                'total_inafecto_cent' => $tributo('9998', 'TaxableAmount'), 'total_igv_cent' => $tributo('1000', 'TaxAmount'),
                'total_icbper_cent' => $tributo('7152', 'TaxAmount'), 'total_recargo_cent' => centimosDe($x, '/*/cac:LegalMonetaryTotal/cbc:ChargeTotalAmount'),
                'importe_total_cent' => centimosDe($x, '/*/cac:LegalMonetaryTotal/cbc:PayableAmount'),
            ])->toBe($esperado);
        $lineas = $x->query('/*/cac:InvoiceLine | /*/cac:CreditNoteLine');
        foreach ($caso['esperado']['lineas'] as $i => $linea) {
            $ruta = $lineas->item($i)->getNodePath();
            expect(centimosDe($x, "$ruta/cbc:LineExtensionAmount"))->toBe($linea['valor_venta_cent'])
                ->and(centimosDe($x, "$ruta/cac:TaxTotal/cac:TaxSubtotal[1]/cbc:TaxAmount"))->toBe($linea['igv_cent'])
                ->and($x->evaluate("string($ruta/cac:TaxTotal/cac:TaxSubtotal[1]/cac:TaxCategory/cbc:Percent)"))->toBe(Importe::tasa($caso['entrada']['lineas'][$i]['tasa_bp']));
        }
    }
})->with(casosParaXml());

it('el XML dice quién, cuándo y qué número', function () {
    $documento = Papeles::deCaso(casosParaXml()['C01'][0], '01');
    $firmado = Papeles::firmar($documento);
    $x = Papeles::buscador($firmado->xml);
    expect($firmado->archivo)->toBe('20100066603-01-F001-7')
        ->and($x->evaluate('string(/*/cbc:ID)'))->toBe('F001-7')
        ->and($x->evaluate('string(/*/cbc:IssueDate)'))->toBe('2026-12-31')->and($x->evaluate('string(/*/cbc:IssueTime)'))->toBe('23:50:00')
        ->and($x->evaluate('string(/*/cac:AccountingSupplierParty//cbc:RegistrationName)'))->toBe('Pollería & Brasas "El Buen Sabor" S.A.C.')
        ->and($x->evaluate('string(/*/cac:AccountingCustomerParty//cbc:ID)'))->toBe('20131312955')
        ->and($x->evaluate('string(/*/cac:PaymentTerms/cbc:PaymentMeansID)'))->toBe('Contado')
        ->and($x->evaluate('string(/*/cbc:Note)'))->toBe('SON VEINTIUNO CON 00/100 SOLES');
});

it('la firma se puede comprobar y cualquier cambio la rompe', function () {
    $firmado = Papeles::firmar(Papeles::deCaso(casosParaXml()['C01'][0]));
    $comprobar = function (string $xml): array {
        $x = Papeles::buscador($xml);
        $firma = $x->query('//ds:Signature')->item(0);
        $valida = openssl_verify($x->query('./ds:SignedInfo', $firma)->item(0)->C14N(), base64_decode($x->evaluate('string(./ds:SignatureValue)', $firma)), Papeles::certificado()->certificado, OPENSSL_ALGO_SHA256);
        $resumen = $x->evaluate('string(.//ds:DigestValue)', $firma);
        $firma->parentNode->removeChild($firma);

        return [$valida === 1, base64_encode(hash('sha256', $firma->ownerDocument->C14N() ?: $x->document->C14N(), true)) === $resumen];
    };
    expect($comprobar($firmado->xml))->toBe([true, true])
        ->and($comprobar(str_replace('B001-7', 'B001-8', $firmado->xml)))->toBe([true, false])
        ->and($firmado->xml)->toContain("<ds:DigestValue>$firmado->resumen</ds:DigestValue>");
});

it('arma el resumen diario y la comunicación de baja', function () {
    $dia = new DateTimeImmutable('2026-12-30');
    $hoy = new DateTimeImmutable('2026-12-31');
    $totales = new Totales(1900, 0, 0, 200, 50, 190, 2340);
    $resumen = new ResumenDiario(Papeles::emisor(), $dia, $hoy, 3, [
        new LineaDeResumen('03', 'B001-7', null, $totales, 1050),
        new LineaDeResumen('07', 'BC01-1', new Receptor('1', '45678912', 'Rosa'), $totales, 1050, LineaDeResumen::ANULAR, new Modificacion('03', 'B001-7', '01', 'Error')),
    ]);
    $xml = Papeles::firmar($resumen)->xml;
    $x = Papeles::buscador($xml);
    expect(Esquemas::errores($xml))->toBe([])->and($resumen->archivo())->toBe('20100066603-RC-20261231-3')
        ->and($x->evaluate('string(/*/cbc:ReferenceDate)'))->toBe('2026-12-30')->and($x->evaluate('string(/*/cbc:IssueDate)'))->toBe('2026-12-31')
        ->and($x->evaluate('count(/*/sac:SummaryDocumentsLine[1]/cac:AccountingCustomerParty)'))->toBe(0.0)
        ->and($x->evaluate('string(/*/sac:SummaryDocumentsLine[2]/cac:Status/cbc:ConditionCode)'))->toBe('3')
        ->and($x->evaluate('string(/*/sac:SummaryDocumentsLine[1]/cac:TaxTotal[1]/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent)'))->toBe('10.50');

    $baja = new ComunicacionDeBaja(Papeles::emisor(), $dia, $hoy, 1, [new LineaDeBaja('01', 'F001', 9, 'Cliente equivocado')]);
    expect(Esquemas::errores(Papeles::firmar($baja)->xml))->toBe([])->and($baja->archivo())->toBe('20100066603-RA-20261231-1');
});

it('los esquemas oficiales rechazan un documento mal armado', function () {
    $xml = Papeles::firmar(Papeles::deCaso(casosParaXml()['C01'][0]))->xml;
    expect(Esquemas::errores(str_replace('cbc:DocumentCurrencyCode', 'cbc:Moneda', $xml)))->not->toBe([])
        ->and(motivoDelDocumento(fn () => Esquemas::exigir('<otro/>')))->toBe('formato_no_valido');
});

it('no arma un documento con datos incorrectos', function () {
    $caso = casosParaXml()['C01'][0];
    $con = function (Closure $cambiar) use ($caso): string {
        $cambiar($caso);

        return motivoDelDocumento(fn () => Papeles::deCaso($caso));
    };
    $boleta = Papeles::deCaso($caso);
    $factura = fn (?Receptor $receptor) => motivoDelDocumento(fn () => new DocumentoDeVenta(Papeles::emisor(), '01', 'F001', 1, $boleta->emitidoEn, $receptor, $boleta->lineas, $boleta->totales));
    expect($con(function (array &$c) {
        $c['esperado']['totales']['importe_total_cent']++;
    }))->toBe('totales_distintos')
        ->and($con(function (array &$c) {
            $c['esperado']['totales']['total_igv_cent']++;
            $c['esperado']['totales']['total_gravado_cent']--;
        }))->toBe('totales_distintos')
        ->and($con(function (array &$c) {
            $c['esperado']['totales']['total_icbper_cent'] = 50;
            $c['esperado']['totales']['importe_total_cent'] += 50;
        }))->toBe('bolsas_sin_cantidad')
        ->and($factura(null))->toBe('falta_cliente')
        ->and($factura(new Receptor('6', '20131312954', 'X')))->toBe('ruc_invalido')
        ->and($factura(new Receptor('6', '20131312955', 'X')))->toBe('se armó')
        ->and(motivoDelDocumento(fn () => new DocumentoDeVenta(Papeles::emisor(), '03', 'F001', 1, $boleta->emitidoEn, null, $boleta->lineas, $boleta->totales)))->toBe('numeracion_invalida');
});

it('escribe importes, unitarios y letras sin perder céntimos', function () {
    expect(Importe::enSoles(5))->toBe('0.05')->and(Importe::cantidad(333))->toBe('0.333')->and(Importe::cantidad(2000))->toBe('2')
        ->and(Importe::unitario(1203, 333))->toBe('36.1261261261')->and(Importe::unitario(1900, 1000))->toBe('19.0000000000')
        ->and(MontoEnLetras::deCentimos(0))->toBe('SON CERO CON 00/100 SOLES')
        ->and(MontoEnLetras::deCentimos(10050))->toBe('SON CIEN CON 50/100 SOLES')
        ->and(MontoEnLetras::deCentimos(123456789))->toBe('SON UN MILLÓN DOSCIENTOS TREINTA Y CUATRO MIL QUINIENTOS SESENTA Y SIETE CON 89/100 SOLES')
        ->and(MontoEnLetras::deCentimos(2100100))->toBe('SON VEINTIÚN MIL UNO CON 00/100 SOLES')
        ->and(Ruc::esValido('20131312955'))->toBeTrue()->and(Ruc::esValido('20131312950'))->toBeFalse();
});

it('acepta solo un certificado que sirva para la empresa', function () {
    $motivo = function (Closure $abrir): string {
        try {
            $abrir();
        } catch (CertificadoInvalido $error) {
            return $error->motivo->value;
        }

        return 'sirve';
    };
    $ahora = new DateTimeImmutable;
    $certificado = Papeles::certificado();
    expect($motivo(fn () => $certificado->exigirUtil(Papeles::RUC, $ahora)))->toBe('sirve')
        ->and($motivo(fn () => $certificado->exigirUtil('20131312955', $ahora)))->toBe('otro_ruc')
        ->and($motivo(fn () => $certificado->exigirUtil(Papeles::RUC, $ahora->modify('+40 days'))))->toBe('vencido')
        ->and($motivo(fn () => $certificado->exigirUtil(Papeles::RUC, $ahora->modify('-2 days'))))->toBe('todavia_no_vigente')
        ->and($motivo(fn () => Certificado::abrir(Papeles::pfx(), 'otra')))->toBe('archivo_o_clave')
        ->and($motivo(fn () => Certificado::abrir('nada', 'otra')))->toBe('archivo_o_clave')
        ->and(print_r($certificado, true))->not->toContain('PRIVATE')
        ->and(fn () => serialize($certificado))->toThrow(LogicException::class);
});
