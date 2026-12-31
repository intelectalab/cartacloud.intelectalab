<?php

use Core\Notify\Conexion;
use Core\Notify\Correo;
use Core\Notify\DatosDeConexion;
use Core\Notify\Despachar;
use Core\Notify\Mensaje;
use Core\Notify\ModoDeConexion;
use Core\Notify\PorSmtp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Correo\Buzon;
use Tests\Correo\SmtpFalso;

function encolarAviso(string $clave = 'aviso:1', array $parrafos = ['Hola, {nombre} <b>y</b> adiós']): bool
{
    return Correo::encolar($clave, 'prueba', new Mensaje('rosa@ejemplo.com', "Un\r\nasunto", $parrafos, 'Abrir', 'https://ejemplo.com/a#secreto-del-enlace'));
}

function despachar(): int
{
    return app(Despachar::class)->pendientes();
}

it('sin conexión está apagado y no guarda nada', function () {
    Http::preventStrayRequests();
    expect(Correo::activo())->toBeFalse()->and(encolarAviso())->toBeFalse()->and(despachar())->toBe(0);
    $this->assertDatabaseCount('nucleo.correo_envio', 0);
});

it('envía una vez, con el formato del proveedor, y borra el contenido', function () {
    Buzon::conectar();
    Buzon::acepta();

    expect(encolarAviso())->toBeTrue()->and(encolarAviso())->toBeFalse();
    $antes = Buzon::envio();
    expect($antes->contenido)->not->toContain('secreto-del-enlace')->and($antes->destino)->toBe('r***@ejemplo.com');

    expect(despachar())->toBe(1)->and(despachar())->toBe(0);
    Http::assertSentCount(1);
    Http::assertSent(function (Request $peticion) use ($antes): bool {
        $contenido = $peticion['Content'];
        expect($peticion->url())->toBe('https://api.elasticemail.com/v5/emails/transactional')
            ->and($peticion->header('X-Auth-Token'))->toBe([Buzon::CLAVE])
            ->and($peticion->header('Idempotency-Key'))->toBe([$antes->id])
            ->and($peticion['Recipients'])->toBe(['To' => ['rosa@ejemplo.com']])
            ->and($peticion['Options'])->toBe(['TrackOpens' => false, 'TrackClicks' => false])
            ->and($contenido['From'])->toBe('"La Empresa" <hola@ejemplo.com>')
            ->and($contenido['Subject'])->toBe('Un asunto')
            ->and($contenido['Body'][0]['ContentType'])->toBe('Html')
            ->and($contenido['Body'][0]['Content'])->toContain('&#123;nombre&#125; &lt;b&gt;y&lt;/b&gt;', 'href="https://ejemplo.com/a#secreto-del-enlace"')
            ->and($contenido['Body'][1])->toMatchArray(['ContentType' => 'PlainText'])
            ->and($contenido['Body'][1]['Content'])->toContain('Hola, (nombre)');

        return true;
    });
    $despues = Buzon::envio();
    expect([$despues->estado, $despues->contenido, $despues->proveedor_envio_id, $despues->intentos, $despues->en_duda])->toBe(['enviado', null, 'tx-1', 1, false]);
});

it('reintenta con la misma clave cuando no hay respuesta y se detiene al sexto intento', function () {
    Buzon::conectar();
    $claves = [];
    Http::fake(function (Request $peticion) use (&$claves): never {
        $claves[] = $peticion->header('Idempotency-Key')[0];
        throw new ConnectionException('tiempo agotado');
    });
    encolarAviso();
    foreach (range(1, 9) as $_) {
        despachar();
        expect(despachar())->toBe(0);
        Buzon::pasa('181 minutes');
    }
    expect($claves)->toHaveCount(6)->and(array_unique($claves))->toBe([Buzon::envio()->id])
        ->and(Buzon::envio()->estado)->toBe('incierto')->and(Buzon::envio()->contenido)->toBeNull();
});

it('espera antes de reintentar cuando el proveedor está ocupado', function () {
    Buzon::conectar();
    Buzon::rechaza(429, 'rate_limited');
    encolarAviso();
    despachar();
    expect(Buzon::envio())->estado->toBe('pendiente')->en_duda->toBeFalse()->motivo->toBe('no_responde');
    despachar();
    Http::assertSentCount(1);
    Buzon::pasa('2 minutes');
    despachar();
    Http::assertSentCount(2);
});

it('no insiste cuando el rechazo es definitivo', function (int $estado, string $codigo, string $motivo) {
    Buzon::conectar();
    Buzon::rechaza($estado, $codigo);
    encolarAviso();
    despachar();
    Buzon::pasa('1 day');
    despachar();
    Http::assertSentCount(1);
    expect(Buzon::envio())->estado->toBe('fallido')->motivo->toBe($motivo)->contenido->toBeNull();
})->with([
    [401, 'unauthenticated', 'credencial_rechazada'],
    [403, 'forbidden', 'sin_permiso'],
    [403, 'account_under_review', 'cuenta_inactiva'],
    [409, 'domain_not_verified', 'remitente_sin_verificar'],
    [403, 'daily_send_limit_reached', 'limite_alcanzado'],
    [403, 'recipient_not_allowed_on_plan', 'destino_rechazado'],
    [400, 'codigo_nuevo', 'mensaje_rechazado'],
]);

it('un envío cortado a la mitad se repite solo si el proveedor evita el duplicado', function (ModoDeConexion $modo, bool $cambiaLaCuenta, string $estado, int $peticiones) {
    Buzon::conectar($modo);
    Buzon::acepta();
    $smtp = SmtpFalso::instalar();
    encolarAviso();
    DB::table('nucleo.correo_envio')->update(['estado' => 'enviando', 'en_duda' => true, 'intentos' => 1, 'conexion_id' => Conexion::vigente()->id]);
    if ($cambiaLaCuenta) {
        Buzon::conectar($modo);
    }
    despachar();
    Http::assertSentCount($peticiones);
    expect(Buzon::envio()->estado)->toBe($estado)->and($smtp->recibidos)->toBe([]);
})->with([
    'api' => [ModoDeConexion::Api, false, 'enviado', 1],
    'api con otra cuenta' => [ModoDeConexion::Api, true, 'incierto', 0],
    'smtp' => [ModoDeConexion::Smtp, false, 'incierto', 0],
]);

it('por SMTP envía una vez y nunca repite si no sabe si llegó', function (?int $alConectar, ?int $alEnviar, string $estado, ?string $motivo, int $veces) {
    Buzon::conectar(ModoDeConexion::Smtp);
    $smtp = SmtpFalso::instalar();
    $smtp->fallaAlConectar = $alConectar;
    $smtp->fallaAlEnviar = $alEnviar;
    encolarAviso();
    despachar();
    expect(Buzon::envio())->estado->toBe($estado)->motivo->toBe($motivo);
    Buzon::pasa('2 minutes');
    despachar();
    expect($smtp->recibidos)->toHaveCount($veces);
})->with([
    'llega' => [null, null, 'enviado', null, 1],
    'contraseña mala' => [535, null, 'fallido', 'credencial_rechazada', 0],
    'no conecta' => [0, null, 'pendiente', 'no_responde', 0],
    'ocupado' => [null, 451, 'pendiente', 'no_responde', 2],
    'rechazado' => [null, 550, 'fallido', 'mensaje_rechazado', 1],
    'se corta al enviar' => [null, 0, 'incierto', 'sin_confirmar', 1],
]);

it('no envía un aviso vencido ni con el correo apagado', function () {
    Buzon::conectar();
    Buzon::acepta();
    encolarAviso();
    Buzon::pasa('25 hours');
    despachar();
    encolarAviso('aviso:2');
    Conexion::retirar();
    despachar();
    Http::assertNothingSent();
    expect(Buzon::envio()->motivo)->toBe('vencido')->and(Buzon::envio('aviso:2')->motivo)->toBe('sin_conexion');
});

it('se conecta a SMTP siempre con cifrado', function (int $puerto, bool $exigeTls, string $direccion) {
    $transporte = PorSmtp::abrir(new DatosDeConexion(ModoDeConexion::Smtp, 'x', 'a@b.pe', 'A', 'u', $puerto));
    expect($transporte->isTlsRequired())->toBe($exigeTls)->and((string) $transporte)->toBe($direccion);
})->with([[465, false, 'smtps://smtp.elasticemail.com'], [587, true, 'smtp://smtp.elasticemail.com:587'], [2525, true, 'smtp://smtp.elasticemail.com:2525']]);
