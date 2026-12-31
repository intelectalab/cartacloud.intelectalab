<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Pos\Application\IA\EstadoDeIa;
use Pos\Application\IA\LlamadaDentroDeTransaccion;
use Pos\Domain\IA\Uso;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Pos\Infrastructure\IA\RespuestaDelProveedor;
use Tests\IA\Servidor\Ia;

conDosEmpresas();

beforeEach(function () {
    Sleep::fake();
    Tenancy::fijar($this->a->id);
    Ia::guardarClave();
    $this->ia = Ia::falsa();
});

const COSTO_TIPICO = 162;

it('responde, restituye los datos y registra la llamada sin su contenido', function () {
    $this->ia->repite();

    $respuesta = Ia::preguntar('Avisa a Rosa Flores al 987654321');

    expect($respuesta->estado)->toBe(EstadoDeIa::Respondida)
        ->and($respuesta->datos)->toBe(['texto' => 'Avisa a Rosa Flores al 987654321'])
        ->and($respuesta->aviso)->toBeNull()
        ->and($this->ia->recibidas[0]->texto)->toBe('Avisa a [CLIENTE_1] al [TEL_1]')
        ->and(Ia::registros())->toBe([[
            'funcion' => 'prueba', 'proveedor' => 'openai', 'modelo' => 'gpt-6-luna',
            'tokens_entrada' => 2000, 'tokens_salida' => 500, 'costo_mc' => COSTO_TIPICO, 'resultado' => 'ok',
        ]])
        ->and(Ia::consumo())->toBe(COSTO_TIPICO);
});

it('oculta al personal y a los clientes de la empresa aunque nadie los declare', function () {
    DB::table('usuario')->insert(['tenant_id' => $this->a->id, 'nombre' => 'Yéssica Ñahui', 'usuario_pos' => 'yessica']);
    DB::table('cliente')->insert(['tenant_id' => $this->a->id, 'nombre' => 'Zoraida Tupa']);
    $this->ia->repite();

    $respuesta = Ia::preguntar('Yessica atendió a zoraida tupa');

    expect($this->ia->recibidas[0]->texto)->toBe('[TRABAJADOR_1] atendió a [CLIENTE_1]')
        ->and($respuesta->datos)->toBe(['texto' => 'Yessica atendió a zoraida tupa']);
});

it('no usa los nombres de otra empresa', function () {
    Tenancy::ejecutarComo($this->b->id, fn () => DB::table('usuario')->insert(['tenant_id' => $this->b->id, 'nombre' => 'Yéssica Ñahui', 'usuario_pos' => 'yessica']));
    $this->ia->repite();
    Ia::preguntar('Yessica atendió');

    expect($this->ia->recibidas[0]->texto)->toBe('Yessica atendió');
});

it('sin clave responde sin llamar ni registrar', function () {
    DB::table('nucleo.ia_clave')->update(['clave' => null, 'retirada_en' => now()]);

    $respuesta = Ia::preguntar();

    expect($respuesta->estado)->toBe(EstadoDeIa::SinClave)
        ->and($respuesta->aviso)->toContain('todavía no está activada')
        ->and($this->ia->recibidas)->toBe([])
        ->and(Ia::registros())->toBe([]);
});

it('al llegar al tope avisa hasta cuándo y no llama', function () {
    $this->travelTo('2026-12-31 12:00:00');
    Ia::tope(100);

    $respuesta = Ia::preguntar();

    expect($respuesta->estado)->toBe(EstadoDeIa::TopeAlcanzado)
        ->and($respuesta->aviso)->toMatch('/Volverá a funcionar el 1 de (enero|febrero|marzo|abril|mayo|junio|julio|agosto|setiembre|septiembre|octubre|noviembre|diciembre)\./')
        ->and($this->ia->recibidas)->toBe([])
        ->and(Ia::registros()[0])->toMatchArray(['resultado' => 'tope_alcanzado', 'costo_mc' => 0, 'tokens_entrada' => 0])
        ->and(Ia::consumo())->toBe(0);
});

it('lo gastado el mes pasado no cuenta en este', function () {
    DB::table('ia_consumo_mes')->insert(['tenant_id' => $this->a->id, 'mes' => DB::raw("(date_trunc('month', now() at time zone 'America/Lima') - interval '1 month')::date"), 'costo_mc' => 300000, 'tope_mc' => 300000]);
    $this->ia->repite();

    expect(Ia::preguntar()->estado)->toBe(EstadoDeIa::Respondida)->and(Ia::consumo())->toBe(COSTO_TIPICO);
});

it('usa el tope del plan de la empresa y el último configurado', function () {
    Ia::tope(100);
    Ia::tope(500_000);
    Ia::tope(100, 'cadena');
    $this->ia->repite();
    Ia::preguntar();

    expect(DB::table('ia_consumo_mes')->value('tope_mc'))->toBe(500_000);
});

it('una empresa no gasta ni ve el consumo de otra', function () {
    $this->ia->repite();
    Ia::preguntar();

    Tenancy::ejecutarComo($this->b->id, function () {
        expect(Ia::registros())->toBe([])->and(Ia::consumo())->toBeNull();
        $this->ia->repite();
        Ia::preguntar();
        expect(Ia::registros())->toHaveCount(1)->and(Ia::consumo())->toBe(COSTO_TIPICO);
    });
    expect(Ia::registros())->toHaveCount(1)->and(Ia::consumo())->toBe(COSTO_TIPICO);
});

it('reintenta una falla pasajera y respeta la espera que pide el proveedor', function () {
    $this->ia->falla(MotivoDeFallo::DemasiadasPeticiones, 2000)->falla(MotivoDeFallo::NoDisponible)->repite();

    expect(Ia::preguntar()->estado)->toBe(EstadoDeIa::Respondida)
        ->and($this->ia->recibidas)->toHaveCount(3)
        ->and(Ia::registros())->toHaveCount(1);
    Sleep::assertSleptTimes(2);
    Sleep::assertSlept(fn ($duracion) => (int) $duracion->totalMilliseconds === 2000);
});

it('se rinde después de tres intentos', function () {
    $this->ia->falla(MotivoDeFallo::SinConexion)->falla(MotivoDeFallo::SinConexion)->falla(MotivoDeFallo::SinConexion);

    $respuesta = Ia::preguntar();

    expect($respuesta->estado)->toBe(EstadoDeIa::Fallo)
        ->and($respuesta->datosO(fn () => ['texto' => 'plantilla']))->toBe(['texto' => 'plantilla'])
        ->and(Ia::registros()[0])->toMatchArray(['resultado' => 'error', 'costo_mc' => 0])
        ->and(Ia::consumo())->toBe(0);
});

it('no reintenta lo que no se arregla esperando', function (MotivoDeFallo $motivo) {
    $this->ia->falla($motivo);

    expect(Ia::preguntar()->estado)->toBe(EstadoDeIa::Fallo)->and($this->ia->recibidas)->toHaveCount(1);
})->with([MotivoDeFallo::ClaveRechazada, MotivoDeFallo::SinSaldo, MotivoDeFallo::ModeloNoDisponible, MotivoDeFallo::PeticionRechazada, MotivoDeFallo::Tiempo]);

it('no espera más que el límite total', function () {
    $this->ia->falla(MotivoDeFallo::DemasiadasPeticiones, 60_000);

    expect(Ia::preguntar()->estado)->toBe(EstadoDeIa::Fallo)->and($this->ia->recibidas)->toHaveCount(1);
    Sleep::assertNeverSlept();
});

it('si se agota el tiempo, cuenta el costo máximo porque el proveedor pudo cobrarlo', function () {
    $this->ia->falla(MotivoDeFallo::Tiempo);
    Ia::preguntar();

    expect(Ia::registros()[0]['resultado'])->toBe('timeout')
        ->and(Ia::registros()[0]['costo_mc'])->toBeGreaterThan(180)
        ->and(Ia::consumo())->toBe(Ia::registros()[0]['costo_mc']);
});

it('una respuesta que no sirve se cobra, pero no se entrega', function (Closure $paso) {
    $this->ia->hace($paso);
    $respuesta = Ia::preguntar();

    expect($respuesta->estado)->toBe(EstadoDeIa::Fallo)
        ->and($respuesta->datos)->toBeNull()
        ->and(Ia::registros()[0])->toMatchArray(['resultado' => 'error', 'tokens_entrada' => 2000, 'costo_mc' => COSTO_TIPICO])
        ->and(Ia::consumo())->toBe(COSTO_TIPICO);
})->with([
    'incompleta' => [fn () => new RespuestaDelProveedor(null, new Uso(2000, 500), MotivoDeFallo::Incompleta)],
    'negativa' => [fn () => new RespuestaDelProveedor(null, new Uso(2000, 500), MotivoDeFallo::Negativa)],
    'no es JSON' => [fn () => new RespuestaDelProveedor('hola', new Uso(2000, 500))],
    'no cumple el esquema' => [fn () => new RespuestaDelProveedor('{"otro":1}', new Uso(2000, 500))],
    'inventa una referencia' => [fn () => new RespuestaDelProveedor('{"texto":"[TEL_7]"}', new Uso(2000, 500))],
]);

it('un error inesperado tampoco detiene a quien llama ni deja contenido en los registros', function () {
    Exceptions::fake();
    $registro = Log::spy();
    $this->ia->hace(fn () => throw new RuntimeException('inesperado'));

    expect(Ia::preguntar('Llama a Rosa Flores')->estado)->toBe(EstadoDeIa::Fallo)
        ->and(Ia::registros()[0]['resultado'])->toBe('error');
    $registro->shouldNotHaveReceived('warning', fn (string $mensaje, array $datos) => str_contains($mensaje.json_encode($datos), 'Rosa'));
});

it('no envía un texto ilegible ni uno demasiado largo', function (string $texto) {
    expect(Ia::preguntar($texto)->estado)->toBe(EstadoDeIa::Fallo)
        ->and($this->ia->recibidas)->toBe([])
        ->and(Ia::consumo())->toBeNull();
})->with(["987654321 \xFF", str_repeat('hola ', 25_000)]);

it('no se puede llamar dentro de una transacción', function () {
    DB::transaction(fn () => Ia::preguntar());
})->throws(LlamadaDentroDeTransaccion::class);

it('sin empresa fijada no llama', function () {
    Tenancy::olvidar();

    expect(Ia::preguntar()->estado)->toBe(EstadoDeIa::Fallo)->and($this->ia->recibidas)->toBe([]);
});
