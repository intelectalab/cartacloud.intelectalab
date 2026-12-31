<?php

use Core\Sunat\Envio\MotivoDeFallo;
use Core\Sunat\Envio\ServicioDeSunat;
use Illuminate\Support\Facades\DB;
use Tests\Comprobantes\Local;
use Tests\Comprobantes\SunatFalsa;
use Tests\Sunat\Papeles;

conDosEmpresas();

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfDay()->addDays(5)->setTime(18, 0));
    $this->hoy = now('UTC')->toImmutable();
    $this->sunat = SunatFalsa::encender();
    $this->local = Local::abrir($this->a)->conCertificado();
});

function intentosDe(string $id): array
{
    return test()->local->dentro(fn () => DB::table('comprobante_envio')->where('comprobante_id', $id)->orderBy('intento')->pluck('resultado')->all());
}

it('envía la factura una sola vez y guarda la constancia', function () {
    $id = $this->local->vender('01');
    Local::enviar();
    Local::enviar();

    expect($this->sunat->archivos())->toBe(['20111111111-01-F001-1'])
        ->and($this->local->ver($id))->toMatchArray(['estado' => 'aceptado', 'tiene_xml' => true, 'tiene_constancia' => true, 'que_paso' => 'SUNAT lo aceptó.'])
        ->and(intentosDe($id))->toBe(['aceptado']);
});

it('la fecha de emisión es la de la venta aunque se envíe después', function () {
    $this->local->vender('01');
    $this->travelTo($this->hoy->addDays(2));
    Local::enviar();

    $xml = Papeles::buscador($this->sunat->recibidos[0][1]);
    expect($xml->evaluate('string(/*/cbc:IssueDate)'))->toBe($this->hoy->toDateString());
});

it('un corte se reintenta con el mismo documento y sin duplicar', function () {
    $id = $this->local->vender('01');
    $this->sunat->respuestas = [SunatFalsa::fallo(MotivoDeFallo::Tiempo), SunatFalsa::fallo(MotivoDeFallo::YaRegistrado, '1033')];
    $this->sunat->guardaCopia = true;
    Local::enviar();
    Local::enviar();
    expect($this->sunat->recibidos)->toHaveCount(1)->and($this->local->fila($id)->estado)->toBe('emitido');

    $this->travel(2)->minutes();
    Local::enviar();
    expect($this->sunat->recibidos)->toHaveCount(2)
        ->and($this->sunat->recibidos[1])->toBe($this->sunat->recibidos[0])
        ->and($this->local->fila($id)->estado)->toBe('aceptado')
        ->and(intentosDe($id))->toBe(['error_red', 'aceptado']);
});

it('la espera entre intentos crece y al agotarse se detiene y avisa', function () {
    config()->set('sunat.intentos_como_maximo', 3);
    $id = $this->local->vender('01');
    $this->sunat->respuestas = array_fill(0, 3, SunatFalsa::fallo(MotivoDeFallo::NoDisponible, '0109'));
    foreach ([0, 1, 1, 1, 60, 60] as $minutos) {
        $this->travel($minutos)->minutes();
        Local::enviar();
    }

    expect(intentosDe($id))->toBe(['error_sunat', 'error_sunat', 'error_sunat'])
        ->and($this->local->ver($id))->toMatchArray(['estado' => 'emitido', 'envio_detenido' => 'intentos'])
        ->and($this->local->ver($id)['puede']['reenvio'])->toBeTrue();
    $this->local->api("comprobantes/$id/reintento")->assertOk();
    Local::enviar();
    expect($this->local->fila($id)->estado)->toBe('aceptado');
});

it('un rechazo avisa con su motivo y la caja sigue vendiendo', function () {
    $id = $this->local->vender('01');
    $this->sunat->respuestas = [['2329', []]];
    Local::enviar();

    $ficha = $this->local->ver($id);
    expect($ficha['estado'])->toBe('rechazado')->and($ficha['que_hacer'])->toContain('emite uno nuevo')
        ->and($ficha['envios'][0])->toMatchArray(['resultado' => 'rechazado', 'codigo_sunat' => '2329', 'mensaje' => 'Respuesta de prueba'])
        ->and($ficha['puede'])->toBe(['nota' => false, 'baja' => false, 'factura' => false, 'reenvio' => false, 'emitir_de_nuevo' => true])
        ->and($this->local->dentro(fn () => DB::table('bandeja_revision')->whereNull('resuelto_en')->pluck('tipo', 'referencia_id')->all()))->toBe([$id => 'comprobante_rechazado']);
    $this->local->api("comprobantes/$id/reintento")->assertConflict();
    expect($this->local->fila($this->local->vender('01'))->correlativo)->toBe(2);
});

it('un error de datos conserva el número y se puede volver a enviar', function () {
    $id = $this->local->vender('01');
    $this->sunat->respuestas = [SunatFalsa::fallo(MotivoDeFallo::ContenidoRechazado, '1034', 'Dato incorrecto')];
    Local::enviar();
    expect($this->local->ver($id))->toMatchArray(['estado' => 'emitido', 'envio_detenido' => 'contenido']);

    $this->local->api("comprobantes/$id/reintento")->assertOk();
    Local::enviar();
    expect($this->local->fila($id)->estado)->toBe('aceptado')->and($this->sunat->archivos())->toBe(['20111111111-01-F001-1', '20111111111-01-F001-1']);
});

it('observado vale y muestra la observación', function () {
    $id = $this->local->vender('01');
    $this->sunat->respuestas = [['0', ['4252 - Un dato no es el esperado']]];
    Local::enviar();

    expect($this->local->ver($id))->toMatchArray(['estado' => 'observado'])
        ->and($this->local->ver($id)['envios'][0]['mensaje'])->toContain('4252');
});

it('si SUNAT no acepta la clave deja de insistir', function () {
    $this->local->vender('01');
    $this->local->vender('01');
    $this->sunat->respuestas = [SunatFalsa::fallo(MotivoDeFallo::Credenciales, '0102')];
    Local::enviar();
    $this->travel(2)->hours();
    Local::enviar();

    expect($this->sunat->recibidos)->toHaveCount(1);
    $this->local->api('configuracion/sunat', metodo: 'GET')->assertJson(['situacion' => 'clave_rechazada', 'pendientes' => 2]);
});

it('no acepta la constancia de otro documento', function () {
    $id = $this->local->vender('01');
    app()->bind(ServicioDeSunat::class, fn () => new class implements ServicioDeSunat
    {
        public function enviar($documento, $clave): string
        {
            return Papeles::constancia('F001-99');
        }

        public function enviarResumen($documento, $clave): string
        {
            return 'T1';
        }

        public function consultarTicket(string $ticket, $clave): ?string
        {
            return null;
        }

        public function buscarConstancia(string $tipo, string $serie, int $correlativo, $clave): ?string
        {
            return null;
        }

        public function comprobarClave($clave): void {}
    });
    Local::enviar();

    expect($this->local->fila($id)->estado)->toBe('emitido')->and(intentosDe($id))->toBe(['error_sunat']);
});

it('las boletas van al día siguiente en un solo resumen por local y fecha', function () {
    $ids = [$this->local->vender(), $this->local->vender()];
    Local::enviar();
    expect($this->sunat->recibidos)->toBe([])
        ->and($this->local->ver($ids[0]))->toMatchArray(['estado' => 'emitido', 'tiene_xml' => true, 'que_paso' => 'Se enviará en el resumen de boletas de ese día.']);

    $this->travelTo($this->hoy->addDay()->setTime(7, 59));
    Local::enviar();
    expect($this->sunat->recibidos)->toBe([]);

    $this->travelTo($this->hoy->addDay()->setTime(8, 1));
    $this->sunat->respuestas = [null];
    Local::enviar();
    expect($this->sunat->archivos())->toBe(["20111111111-RC-{$this->hoy->addDay()->format('Ymd')}-1"])->and($this->local->fila($ids[0])->estado)->toBe('enviado');
    foreach ([1, 1, 1] as $minutos) {
        $this->travel($minutos * 61)->seconds();
        Local::enviar();
    }

    expect($this->sunat->archivos())->toHaveCount(1)
        ->and(array_map(fn (string $id): string => $this->local->fila($id)->estado, $ids))->toBe(['aceptado', 'aceptado'])
        ->and($this->local->ver($ids[1]))->toMatchArray(['tiene_constancia' => true, 'resumen' => ['numero' => "RC-{$this->hoy->addDay()->format('Ymd')}-1", 'estado' => 'aceptado']])
        ->and(Papeles::buscador($this->sunat->recibidos[0][1])->evaluate('string(/*/cbc:ReferenceDate)'))->toBe($this->hoy->toDateString());
});

it('un resumen rechazado al primer intento deja reenviar sus boletas en otro', function () {
    $id = $this->local->vender();
    $this->travelTo($this->hoy->addDay()->setTime(9, 0));
    Local::enviar();
    $this->sunat->respuestas = [['2220', []]];
    $this->travel(2)->minutes();
    Local::enviar();
    expect($this->local->fila($id)->estado)->toBe('rechazado');

    $this->local->api("comprobantes/$id/reintento")->assertOk();
    Local::enviar();
    $this->travel(2)->minutes();
    Local::enviar();
    expect($this->sunat->archivos())->toBe(["20111111111-RC-{$this->hoy->addDay()->format('Ymd')}-1", "20111111111-RC-{$this->hoy->addDay()->format('Ymd')}-2"])->and($this->local->fila($id)->estado)->toBe('aceptado');
});

it('si no hay certeza de lo que recibió SUNAT no marca nada como rechazado', function () {
    $id = $this->local->vender();
    $this->travelTo($this->hoy->addDay()->setTime(9, 0));
    $this->sunat->respuestas = [SunatFalsa::fallo(MotivoDeFallo::Tiempo)];
    Local::enviar();
    $this->travel(2)->minutes();
    Local::enviar();
    $this->sunat->respuestas = [['2223', []]];
    $this->travel(2)->minutes();
    Local::enviar();

    expect($this->local->ver($id))->toMatchArray(['estado' => 'enviado', 'envio_detenido' => 'sin_certeza'])
        ->and($this->local->ver($id)['puede']['reenvio'])->toBeFalse();
});

it('con el envío apagado o sin certificado no envía ni cambia nada', function (Closure $apagar) {
    $id = $this->local->vender('01');
    $apagar();
    Local::enviar();

    expect($this->sunat->recibidos)->toBe([])
        ->and($this->local->ver($id))->toMatchArray(['estado' => 'emitido', 'tiene_xml' => false, 'que_paso' => 'Todavía no se envió a SUNAT: el envío está apagado.'])
        ->and(intentosDe($id))->toBe([]);
})->with([
    'apagado' => [fn () => config()->set('sunat.ambiente', null)],
    'ambiente desconocido' => [fn () => config()->set('sunat.ambiente', 'otro')],
    'sin certificado' => [fn () => test()->local->api('configuracion/sunat/credencial/retiro', ['motivo' => 'Prueba'])->assertOk()],
]);

it('una empresa no envía ni toca lo de otra', function () {
    $ajeno = Local::abrir($this->b, 'Beto');
    $deB = $ajeno->vender('01');
    $deA = $this->local->vender('01');
    Local::enviar();

    expect($this->sunat->archivos())->toBe(['20111111111-01-F001-1'])
        ->and($ajeno->fila($deB)->estado)->toBe('emitido')
        ->and($ajeno->dentro(fn () => [DB::table('comprobante_archivo')->count(), DB::table('credencial_sunat')->count()]))->toBe([0, 0]);
    foreach (["comprobantes/$deA", "comprobantes/$deA/xml", "comprobantes/$deA/constancia"] as $ruta) {
        $ajeno->api($ruta, metodo: 'GET')->assertNotFound();
    }
    foreach (['nota-credito', 'baja', 'reintento'] as $accion) {
        $ajeno->api("comprobantes/$deA/$accion", ['motivo' => 'Prueba', 'motivo_codigo' => '01'])->assertNotFound();
    }
});
