<?php

use Core\Sunat\Envio\Constancia;
use Core\Sunat\Envio\FalloDeEnvio;
use Core\Sunat\Envio\MotivoDeFallo;
use Core\Sunat\Envio\Paquete;
use Core\Sunat\Envio\ServicioWeb;
use Core\Sunat\Firma\DocumentoFirmado;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Sunat\Papeles;

const SERVICIO_DE_MENTIRA = 'https://sunat.invalid/servicio';
const CONSULTA_DE_MENTIRA = 'https://sunat.invalid/consulta';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->servicio = new ServicioWeb(SERVICIO_DE_MENTIRA, CONSULTA_DE_MENTIRA, 1, 2);
    $this->documento = new DocumentoFirmado('20100066603-01-F001-7', '<factura/>', 'x');
});

function falloDe(Closure $llamada): ?MotivoDeFallo
{
    try {
        $llamada();
    } catch (FalloDeEnvio $fallo) {
        return $fallo->motivo;
    }

    return null;
}

it('envía el documento comprimido con el usuario SOL y lee la constancia', function () {
    Http::fake([SERVICIO_DE_MENTIRA => Http::response(Papeles::respuesta('sendBill', ['applicationResponse' => base64_encode(Papeles::constancia('F001-7'))]))]);
    $constancia = Constancia::leer($this->servicio->enviar($this->documento, Papeles::clave()));
    expect($constancia->resultado->value)->toBe('aceptado')->and($constancia->documento)->toBe('F001-7')->and($constancia->codigo)->toBe('0');

    Http::assertSent(function (Request $peticion) {
        $x = new DOMDocument;
        $x->loadXML($peticion->body());
        $de = fn (string $nombre) => $x->getElementsByTagNameNS('*', $nombre)->item(0)->textContent;

        return $de('Username') === '20100066603PRUEBA01' && $de('Password') === 'no<es>real&' && $de('fileName') === '20100066603-01-F001-7.zip'
            && Paquete::abrir(base64_decode($de('contentFile'))) === '<factura/>' && $peticion->header('SOAPAction') === ['urn:sendBill'];
    });
});

it('distingue aceptado, observado y rechazado', function () {
    $leer = fn (string $codigo, array $notas = []) => Constancia::leer(Papeles::constancia('F001-7', $codigo, 'Texto', $notas));
    expect($leer('0')->resultado->value)->toBe('aceptado')
        ->and($leer('0', ['4252 - El dato no cumple'])->resultado->value)->toBe('observado')
        ->and($leer('0', ['4252 - El dato no cumple'])->observaciones)->toBe(['4252 - El dato no cumple'])
        ->and($leer('2335')->resultado->value)->toBe('rechazado')->and($leer('4000')->resultado->value)->toBe('observado');
});

it('no confía en una constancia que no se entiende', function (string $paquete) {
    expect(falloDe(fn () => Constancia::leer($paquete)))->toBe(MotivoDeFallo::RespuestaInvalida);
})->with([
    'no es zip' => ['cualquier cosa'],
    'otro documento' => [fn () => Paquete::cerrar('a', '<otro/>')],
    'con entidades' => [fn () => Paquete::cerrar('a', '<!DOCTYPE a [<!ENTITY b SYSTEM "file:///c:/x">]><ApplicationResponse>&b;</ApplicationResponse>')],
    'sin código' => [fn () => Papeles::constancia('F001-7', '')],
]);

it('entiende por qué falló el envío', function (mixed $respuesta, MotivoDeFallo $motivo) {
    Http::fake([SERVICIO_DE_MENTIRA => $respuesta]);
    expect(falloDe(fn () => $this->servicio->enviar($this->documento, Papeles::clave())))->toBe($motivo);
})->with([
    'clave' => [fn () => Http::response(Papeles::falla('0102', 'Usuario o contraseña incorrectos'), 500), MotivoDeFallo::Credenciales],
    'ya estaba' => [fn () => Http::response(Papeles::falla('1033', 'Registrado previamente'), 500), MotivoDeFallo::YaRegistrado],
    'datos' => [fn () => Http::response(Papeles::falla('1078', 'Error de datos'), 500), MotivoDeFallo::ContenidoRechazado],
    'servicio' => [fn () => Http::response(Papeles::falla('0109', 'No puede responder'), 500), MotivoDeFallo::NoDisponible],
    'caído' => [fn () => Http::response('<html>', 503), MotivoDeFallo::NoDisponible],
    'raro' => [fn () => Http::response('hola'), MotivoDeFallo::RespuestaInvalida],
    'tiempo' => [fn () => fn () => throw new ConnectionException('cURL error 28: timeout'), MotivoDeFallo::Tiempo],
    'sin red' => [fn () => fn () => throw new ConnectionException('cURL error 6: host'), MotivoDeFallo::SinConexion],
]);

it('sigue el resumen por su ticket', function () {
    Http::fakeSequence(SERVICIO_DE_MENTIRA)
        ->push(Papeles::respuesta('sendSummary', ['ticket' => '202600000123']))
        ->push(Papeles::respuesta('getStatus', ['statusCode' => '98']))
        ->push(Papeles::respuesta('getStatus', ['statusCode' => '0', 'content' => base64_encode(Papeles::constancia('RC-20261231-1'))]))
        ->push(Papeles::respuesta('getStatus', ['statusCode' => '99', 'content' => base64_encode(Papeles::constancia('RC-20261231-1', '2220'))]))
        ->push(Papeles::respuesta('getStatus', ['statusCode' => '0127']));
    $clave = Papeles::clave();
    expect($this->servicio->enviarResumen($this->documento, $clave))->toBe('202600000123')
        ->and($this->servicio->consultarTicket('202600000123', $clave))->toBeNull()
        ->and(Constancia::leer($this->servicio->consultarTicket('202600000123', $clave))->resultado->value)->toBe('aceptado')
        ->and(Constancia::leer($this->servicio->consultarTicket('202600000123', $clave))->resultado->value)->toBe('rechazado')
        ->and(falloDe(fn () => $this->servicio->consultarTicket('202600000123', $clave)))->toBe(MotivoDeFallo::TicketDesconocido);
});

it('comprueba la clave SOL sin enviar ningún comprobante', function () {
    Http::fakeSequence(SERVICIO_DE_MENTIRA)->push(Papeles::falla('0127', 'El ticket no existe'), 500)->push(Papeles::falla('0104', 'Clave incorrecta'), 500);
    expect(falloDe(fn () => $this->servicio->comprobarClave(Papeles::clave())))->toBeNull()
        ->and(falloDe(fn () => $this->servicio->comprobarClave(Papeles::clave())))->toBe(MotivoDeFallo::Credenciales);
    Http::assertSent(fn (Request $peticion) => ! str_contains($peticion->body(), 'contentFile'));
});

it('busca la constancia de un comprobante que SUNAT ya tenía', function () {
    Http::fake([CONSULTA_DE_MENTIRA => Http::response(Papeles::respuesta('getStatusCdr', ['statusCode' => '0004', 'content' => base64_encode(Papeles::constancia('F001-7'))]))]);
    expect(Constancia::leer($this->servicio->buscarConstancia('01', 'F001', 7, Papeles::clave()))->documento)->toBe('F001-7')
        ->and(new ServicioWeb(SERVICIO_DE_MENTIRA, null, 1, 2)->buscarConstancia('01', 'F001', 7, Papeles::clave()))->toBeNull()
        ->and(fn () => new ServicioWeb('http://sunat.invalid', null, 1, 2))->toThrow(LogicException::class)
        ->and(print_r(Papeles::clave(), true))->not->toContain('real');
});
