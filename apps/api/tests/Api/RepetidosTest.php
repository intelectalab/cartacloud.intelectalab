<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Aislamiento\Trabajos\TrabajoDePrueba;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();
beforeEach(fn () => $this->clave = (string) Str::uuid());

it('cinco envíos iguales dejan un registro y cinco respuestas idénticas', function () {
    rutaProtegida(fn (Request $peticion) => response()->json(['id' => crearLocal($peticion)->id], 201));

    $respuestas = array_map(function () {
        $respuesta = enviar();

        return [$respuesta->getStatusCode(), $respuesta->headers->get('Content-Type'), $respuesta->getContent()];
    }, range(1, 5));

    expect($respuestas[0][0])->toBe(201)
        ->and(array_unique($respuestas, SORT_REGULAR))->toHaveCount(1)
        ->and(guardados($this->a))->toBe([1, 1]);
});

it('conserva el orden de los campos de la respuesta', function () {
    rutaProtegida(fn () => ['zeta' => 1, 'b' => 'ñ/', 'a' => ['y' => 1, 'x' => 2]]);

    $primera = enviar()->getContent();

    expect(enviar()->getContent())->toBe($primera);
});

it('repite también un 204', function () {
    rutaProtegida(function (Request $peticion) {
        crearLocal($peticion);

        return response()->noContent();
    });
    enviar()->assertNoContent();

    enviar()->assertNoContent();
    expect(guardados($this->a))->toBe([1, 1]);
});

it('sin clave o con una que no es UUID responde falta_clave_de_operacion', function (array $cabeceras) {
    rutaProtegida(crearLocal(...));

    $this->postJson('v1/locales', [], $cabeceras)->assertBadRequest()->assertJsonPath('codigo', 'falta_clave_de_operacion');
    expect(guardados($this->a))->toBe([0, 0]);
})->with([[[]], [['Idempotency-Key' => '']], [['Idempotency-Key' => '123']]]);

it('la misma clave en mayúsculas es la misma operación', function () {
    rutaProtegida(crearLocal(...));
    enviar()->assertCreated();

    enviar(clave: strtoupper($this->clave))->assertCreated();
    expect(guardados($this->a))->toBe([1, 1]);
});

it('la misma clave con otros datos responde clave_reutilizada', function () {
    rutaProtegida(crearLocal(...));
    enviar(['nombre' => 'Sur'])->assertCreated();

    enviar(['nombre' => 'Norte'])->assertUnprocessable()->assertJsonPath('codigo', 'clave_reutilizada');
    expect(guardados($this->a))->toBe([1, 1]);
});

it('la misma clave en otra ruta responde clave_reutilizada', function (string $uri) {
    rutaProtegida(crearLocal(...));
    rutaProtegida(crearLocal(...), uri: 'otros');
    enviar()->assertCreated();

    enviar(uri: $uri)->assertUnprocessable()->assertJsonPath('codigo', 'clave_reutilizada');
    expect(guardados($this->a))->toBe([1, 1]);
})->with(['otra ruta' => 'otros', 'otra consulta' => 'locales?modo=1']);

it('la misma clave de otra persona responde clave_reutilizada', function () {
    rutaProtegida(crearLocal(...));
    [$una, $otra] = Tenancy::ejecutarComo($this->a->id, fn () => [Equipo::persona('una'), Equipo::persona('otra')]);
    $this->actingAs(new GenericUser(['id' => $una]));
    enviar()->assertCreated();
    $this->actingAs(new GenericUser(['id' => $otra]));

    enviar()->assertUnprocessable()->assertJsonPath('codigo', 'clave_reutilizada');
});

it('la misma clave con otro archivo u otro formulario responde clave_reutilizada', function (array $primero, array $segundo) {
    rutaProtegida(crearLocal(...));
    $cabeceras = ['Idempotency-Key' => $this->clave];
    $this->post('v1/locales', $primero, $cabeceras)->assertCreated();

    $this->post('v1/locales', $primero, $cabeceras)->assertCreated();
    $this->post('v1/locales', $segundo, $cabeceras)->assertUnprocessable()->assertJsonPath('codigo', 'clave_reutilizada');
})->with([
    'formulario' => [['nombre' => 'Sur'], ['nombre' => 'Norte']],
    'archivo' => [
        fn () => ['foto' => UploadedFile::fake()->createWithContent('foto.txt', 'uno')],
        fn () => ['foto' => UploadedFile::fake()->createWithContent('foto.txt', 'dos')],
    ],
]);

it('la misma clave en dos empresas crea un registro en cada una', function () {
    rutaProtegida(crearLocal(...), $this->a, 'de-a');
    rutaProtegida(crearLocal(...), $this->b, 'de-b');
    $deA = enviar(uri: 'de-a')->assertCreated();
    $deB = enviar(uri: 'de-b')->assertCreated();

    expect($deA->json('id'))->not->toBe($deB->json('id'))
        ->and(guardados($this->a))->toBe([1, 1])
        ->and(guardados($this->b))->toBe([1, 1]);
});

it('si la operación falla no queda la clave ni el registro, y se puede reintentar', function (Closure $fallar, int $estado) {
    $falla = true;
    rutaProtegida(function (Request $peticion) use (&$falla, $fallar) {
        $local = crearLocal($peticion);

        return $falla ? $fallar() : $local;
    });

    enviar()->assertStatus($estado);
    expect(guardados($this->a))->toBe([0, 0]);

    $falla = false;
    enviar()->assertCreated();
    expect(guardados($this->a))->toBe([1, 1]);
})->with([
    'responde 422' => [fn () => response()->json([], 422), 422],
    'redirige' => [fn () => redirect('/up'), 302],
    'lanza una excepción' => [fn () => throw new DomainException('falla'), 500],
    'falla la base' => [fn () => DB::select('select * from no_existe'), 500],
    'oculta una falla de la base' => [fn () => rescue(fn () => DB::select('select * from no_existe'), response()->json(['bien' => true]), false), 500],
    'responde algo que no es JSON' => [fn () => response('texto'), 500],
    'responde un archivo' => [fn () => response()->streamDownload(fn () => print ('x')), 500],
]);

it('sin empresa fijada no ejecuta la operación', function () {
    $ejecutada = false;
    enLaApi(fn () => Route::post('locales', function () use (&$ejecutada) {
        $ejecutada = true;
    })->middleware('evitar-repetidos'));

    enviar()->assertInternalServerError();
    expect($ejecutada)->toBeFalse();
});

it('la espera limitada no alcanza a la operación', function () {
    $normal = DB::scalar('show lock_timeout');
    rutaProtegida(fn () => ['espera' => DB::scalar('show lock_timeout')]);

    enviar()->assertJsonPath('espera', $normal);
});

it('un trabajo en cola sale una sola vez y solo si se confirma', function () {
    $this->salirDeLaTransaccionDePrueba();
    TrabajoDePrueba::$vistos = [];
    rutaProtegida(function (Request $peticion) {
        crearLocal($peticion);
        TrabajoDePrueba::dispatch()->deTenant($this->a->id);

        return response()->json(['antes_de_confirmar' => count(TrabajoDePrueba::$vistos)], $peticion->integer('estado'));
    });

    try {
        enviar(['estado' => 422])->assertUnprocessable();
        expect(TrabajoDePrueba::$vistos)->toBe([]);

        enviar(['estado' => 201])->assertCreated()->assertJsonPath('antes_de_confirmar', 0);
        enviar(['estado' => 201])->assertCreated();
        expect(TrabajoDePrueba::$vistos)->toHaveCount(1)
            ->and(TrabajoDePrueba::$vistos[0][1])->toHaveCount(2)
            ->and(guardados($this->a))->toBe([1, 1]);
    } finally {
        borrarLoConfirmado($this->a);
    }
});

it('todas las conexiones de cola esperan la confirmación', function () {
    foreach (['sync', 'database', 'redis'] as $conexion) {
        expect(config("queue.connections.$conexion.after_commit"))->toBeTrue();
    }
});
