<?php

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\TenantAjeno;
use Core\Auth\Tenancy\TenantNoFijado;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Aislamiento\Modelos\LocalDePrueba;

conDosEmpresas();
beforeEach(function () {
    $this->registro = tempnam(sys_get_temp_dir(), 'registro');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->registro]);
    Log::forgetChannel('single');
});
afterEach(function () {
    Log::getLogger()->close();
    unlink($this->registro);
});

function fallarEnPostgres(string $estado): void
{
    DB::unprepared("do $$ begin raise exception 'falla' using errcode = '$estado'; end $$");
}

function conAccept(): array
{
    return ['con Accept' => [['Accept' => 'application/json']], 'sin Accept' => [[]]];
}

dataset('fallas', [
    'un problema propio' => [fn () => throw Problema::de(CodigoDeError::ClaveVencida), 409, 'clave_vencida'],
    'validación' => [fn () => throw ValidationException::withMessages(['nombre' => ['uno', 'dos']]), 422, 'datos_invalidos'],
    'sin sesión' => [fn () => throw new AuthenticationException, 401, 'no_autorizado'],
    'sin permiso' => [fn () => throw new AuthorizationException, 403, 'sin_capacidad'],
    'modelo inexistente' => [fn () => throw new ModelNotFoundException, 404, 'no_encontrado'],
    'contenido grande' => [fn () => throw new PostTooLargeException, 413, 'contenido_muy_grande'],
    'dato repetido' => [fn () => fallarEnPostgres('23505'), 409, 'ya_existe'],
    'relación inexistente' => [fn () => fallarEnPostgres('23503'), 422, 'relacion_invalida'],
    'espera agotada' => [fn () => fallarEnPostgres('55P03'), 409, 'operacion_en_curso'],
    'base apagándose' => [fn () => fallarEnPostgres('57P01'), 503, 'servicio_no_disponible'],
    'conexión rota' => [fn () => fallarEnPostgres('08006'), 503, 'servicio_no_disponible'],
    'base sin respuesta' => [function () {
        config(['database.connections.caida' => [...config('database.connections.pgsql'), 'host' => '/no-existe']]);
        DB::connection('caida')->select('select 1');
    }, 503, 'servicio_no_disponible'],
    'transacción con la base sin respuesta' => [function () {
        config(['database.connections.caida' => [...config('database.connections.pgsql'), 'host' => '/no-existe']]);
        DB::connection('caida')->beginTransaction();
    }, 503, 'servicio_no_disponible'],
    'http 400' => [fn () => abort(400), 400, 'peticion_mal_formada'],
    'http 401' => [fn () => abort(401), 401, 'no_autorizado'],
    'http 403' => [fn () => abort(403), 403, 'sin_capacidad'],
    'http 404' => [fn () => abort(404), 404, 'no_encontrado'],
    'http 409' => [fn () => abort(409), 409, 'ya_existe'],
    'http 422' => [fn () => abort(422), 422, 'datos_invalidos'],
    'http 503' => [fn () => abort(503), 503, 'servicio_no_disponible'],
    'http sin código propio' => [fn () => abort(418), 500, 'error_interno'],
    'empresa sin fijar' => [fn () => throw new TenantNoFijado, 500, 'error_interno'],
    'empresa ajena' => [fn () => throw new TenantAjeno, 500, 'error_interno'],
    'otro error de la base' => [fn () => DB::select('select * from no_existe'), 500, 'error_interno'],
    'cualquier otra' => [fn () => throw new DomainException('secreto'), 500, 'error_interno'],
]);

it('traduce cada falla', function (Closure $falla, int $estado, string $codigo, array $cabeceras) {
    enLaApi(fn () => Route::get('falla', $falla));

    $respuesta = $this->get('v1/falla', $cabeceras)->assertStatus($estado)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('codigo', $codigo)->assertJsonPath('status', $estado);

    expect($respuesta->json('referencia') !== null)->toBe($codigo === 'error_interno');
})->with('fallas')->with(conAccept(...));

it('informa el primer mensaje de cada campo', function () {
    enLaApi(fn () => Route::get('falla', fn () => throw ValidationException::withMessages(['a' => ['uno', 'dos'], 'b.0.c' => ['tres']])));

    expect($this->get('v1/falla')->json('campos'))->toBe(['a' => 'uno', 'b.0.c' => 'tres']);
});

it('una ruta inexistente y un método no permitido usan el mismo formato', function (array $cabeceras) {
    enLaApi(fn () => Route::get('leer', fn () => []));

    foreach (['v1/no-existe', 'v1'] as $uri) {
        $this->get($uri, $cabeceras)->assertNotFound()->assertJsonPath('codigo', 'no_encontrado')
            ->assertHeader('Content-Type', 'application/problem+json');
    }
    $this->post('v1/leer', [], $cabeceras)->assertMethodNotAllowed()->assertJsonPath('codigo', 'metodo_no_permitido')
        ->assertHeader('Allow', 'GET, HEAD');
})->with(conAccept(...));

it('conserva cuánto hay que esperar', function () {
    enLaApi(function () {
        Route::get('limitada', fn () => [])->middleware('throttle:1,1');
        Route::get('mantenimiento', fn () => throw new HttpException(503, headers: ['Retry-After' => 60]));
    });
    $this->get('v1/limitada')->assertOk();

    $this->get('v1/limitada')->assertTooManyRequests()->assertJsonPath('codigo', 'demasiados_intentos')
        ->assertHeader('Retry-After');
    $this->get('v1/mantenimiento')->assertHeader('Retry-After', '60');
});

it('un límite con respuesta propia usa el mismo formato', function () {
    RateLimiter::for('cerrado', fn () => Limit::perMinute(1)->response(fn () => response('no', 429)));
    enLaApi(fn () => Route::get('limitada', fn () => [])->middleware('throttle:cerrado'));

    $this->get('v1/limitada')->assertOk();
    $this->get('v1/limitada')->assertTooManyRequests()->assertJsonPath('codigo', 'demasiados_intentos');
});

it('sin sesión no intenta redirigir', function () {
    enLaApi(fn () => Route::get('privada', fn () => [])->middleware('auth'));

    $this->get('v1/privada')->assertUnauthorized()->assertJsonPath('codigo', 'no_autorizado');
});

it('un registro ajeno y uno inexistente responden lo mismo', function () {
    enLaApi(fn () => Route::get('locales-de-prueba/{id}', fn (string $id) => LocalDePrueba::findOrFail($id))->middleware(pedirComo($this->a)));
    $this->get("v1/locales-de-prueba/{$this->a->localId}")->assertOk();

    $ajeno = $this->get("v1/locales-de-prueba/{$this->b->localId}")->assertNotFound();

    expect($ajeno->getContent())->toBe($this->get('v1/locales-de-prueba/999999')->assertNotFound()->getContent());
});

it('una relación ajena y una inexistente responden lo mismo', function () {
    enLaApi(fn () => Route::post('cajas', fn (Request $peticion) => DB::transaction(fn () => [
        'id' => DB::table('caja')->insertGetId([
            'tenant_id' => $this->a->id, 'local_id' => $peticion->input('local_id'), 'nombre' => 'Caja 2',
        ]),
    ]))->middleware(pedirComo($this->a)));
    $this->postJson('v1/cajas', ['local_id' => $this->a->localId])->assertOk();

    $ajena = $this->postJson('v1/cajas', ['local_id' => $this->b->localId])->assertUnprocessable()
        ->assertJsonPath('codigo', 'relacion_invalida');

    expect($ajena->getContent())->toBe($this->postJson('v1/cajas', ['local_id' => 999999])->assertUnprocessable()->getContent());
});

it('un JSON roto responde peticion_mal_formada', function (string $contenido) {
    enLaApi(fn () => Route::post('eco', fn (Request $peticion) => ['datos' => $peticion->all()]));

    $this->call('POST', 'v1/eco', server: ['CONTENT_TYPE' => 'application/json'], content: $contenido)
        ->assertBadRequest()->assertJsonPath('codigo', 'peticion_mal_formada');
})->with(['{"a":', 'hola', '"texto"', '5', 'null']);

it('acepta un objeto, una lista y una petición sin contenido', function (string $contenido) {
    enLaApi(fn () => Route::post('eco', fn (Request $peticion) => ['datos' => $peticion->all()]));

    $this->call('POST', 'v1/eco', server: ['CONTENT_TYPE' => 'application/json'], content: $contenido)->assertOk();
})->with(['{"a":1}', '[1]', '{}', '']);

it('un error interno no revela su mensaje, archivo ni consulta en modo de depuración', function (Closure $falla) {
    config(['app.debug' => true]);
    enLaApi(fn () => Route::get('falla', $falla));

    $contenido = $this->get('v1/falla')->assertInternalServerError()->getContent();

    expect(array_keys(json_decode($contenido, true)))->toBe(['type', 'title', 'status', 'codigo', 'detalle', 'referencia'])
        ->and($contenido)->not->toContain('secreto')->not->toContain('.php')->not->toContain('select');
})->with([
    'excepción' => [fn () => throw new DomainException('secreto')],
    'consulta' => [fn () => DB::select("select 'secreto' from no_existe")],
]);

it('la referencia de la respuesta aparece en el registro', function (Closure $falla) {
    enLaApi(fn () => Route::get('falla', $falla));

    $respuesta = $this->get('v1/falla')->assertInternalServerError();
    $referencia = $respuesta->json('referencia');

    expect($referencia)->toMatch('/^[0-9A-F]{4}-[0-9A-F]{4}$/')
        ->and($respuesta->json('detalle'))->toContain("indica el código $referencia")
        ->and(file_get_contents($this->registro))->toContain($referencia);
})->with([
    'excepción' => [fn () => throw new DomainException('falla')],
    'consulta' => [fn () => DB::select('select * from no_existe')],
    'http' => [fn () => abort(500)],
]);

it('el registro de un error de la base no contiene los datos enviados', function (Closure $envolver) {
    enLaApi(fn () => Route::post('locales', function (Request $peticion) use ($envolver) {
        try {
            DB::table('local')->insert(['tenant_id' => $this->a->id, 'nombre' => $peticion->input('documento'), 'creado_en' => $peticion->input('correo')]);
        } catch (Throwable $falla) {
            throw $envolver($falla);
        }
    })->middleware(pedirComo($this->a)));

    $this->postJson('v1/locales', ['documento' => '45678912', 'correo' => 'ana@ejemplo.pe']);
    $registro = file_get_contents($this->registro);

    expect($registro)->toContain('insert into')->toContain('22007')->toContain('ErroresTest.php')
        ->not->toContain('45678912')->not->toContain('ana@ejemplo.pe');
})->with([
    'directo' => [fn (Throwable $falla) => $falla],
    'dentro de otra excepción' => [fn (Throwable $falla) => new RuntimeException($falla->getMessage(), previous: $falla)],
]);

it('el registro nombra la restricción incumplida, sin el dato que la incumplió', function () {
    enLaApi(fn () => Route::post('empresas', fn () => DB::connection('dueno')->table('empresa')->insert([
        'core_tenant_id' => 1, 'ruc' => '20111111111', 'razon_social' => 'Repetida', 'plan' => 'local',
    ])));

    $this->postJson('v1/empresas')->assertConflict()->assertJsonPath('codigo', 'ya_existe');

    expect(file_get_contents($this->registro))->toContain('empresa_ruc_key')->toContain('23505')->not->toContain('20111111111');
});

it('el registro no guarda los argumentos de las funciones', function () {
    $fallar = fn (string $documento) => throw new DomainException('falla');
    enLaApi(fn () => Route::get('falla', fn () => $fallar('45678912')));

    $this->get('v1/falla')->assertInternalServerError();

    expect(file_get_contents($this->registro))->toContain('DomainException')->not->toContain('45678912');
});

it('no registra como falla lo que es culpa de quien pide', function () {
    enLaApi(fn () => Route::get('falla', fn () => throw Problema::de(CodigoDeError::ClaveVencida)));

    $this->get('v1/falla')->assertConflict();
    $this->get('v1/no-existe')->assertNotFound();

    expect(file_get_contents($this->registro))->toBe('');
});

it('fuera de v1 no cambia la respuesta de /up ni el error de Laravel', function () {
    $this->get('up')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
    $this->get('v10/no-existe')->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8');
});
