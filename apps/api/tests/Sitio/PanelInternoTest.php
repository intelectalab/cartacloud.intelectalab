<?php

use Core\Auth\Interno\AccesoInterno;
use Core\Auth\Interno\EquipoInterno;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Sitio\Documento;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\Fabrica;

const CLAVE_DEL_EQUIPO = 'clave-del-equipo-1';

beforeEach(function () {
    $this->tokenDelEquipo = null;
    AccesoInterno::crearContrasena(AccesoInterno::invitar('Geral', 'geral@ejemplo.com'), CLAVE_DEL_EQUIPO);
});

function entrarAlEquipo(string $contrasena = CLAVE_DEL_EQUIPO): TestResponse
{
    return test()->postJson('v1/backoffice/sesion', ['correo' => 'Geral@ejemplo.com ', 'contrasena' => $contrasena]);
}

function comoEquipo(string $metodo, string $uri, array $datos = []): TestResponse
{
    test()->tokenDelEquipo ??= entrarAlEquipo()->assertCreated()->json('token');

    return test()->withToken(test()->tokenDelEquipo)->json($metodo, "v1/backoffice/$uri", $datos);
}

function crearPagina(array $cambios = []): TestResponse
{
    return comoEquipo('POST', 'sitio', [
        'tipo' => 'pagina', 'ruta' => '/promos', 'titulo' => 'Promos',
        'contenido' => ['descripcion' => 'Las promos', 'secciones' => [['tipo' => 'portada', 'titulo' => 'Hola']]], ...$cambios,
    ]);
}

function idDePagina(): int
{
    return crearPagina()->assertCreated()->json('id');
}

it('ingresa, dice quién es y cierra la sesión', function () {
    entrarAlEquipo('otra-clave-1')->assertUnauthorized();
    comoEquipo('GET', 'sesion')->assertOk()->assertJson(['nombre' => 'Geral', 'correo' => 'geral@ejemplo.com']);
    comoEquipo('POST', 'sesion/cierre')->assertNoContent();
    comoEquipo('GET', 'sesion')->assertUnauthorized();
});

it('separa las cuentas del equipo de las de los restaurantes', function () {
    $empresa = Fabrica::empresaCompleta('20111111111');
    Entrada::persona($empresa->id, 'Ana', RolDeFabrica::Dueno);

    $this->withToken(Entrada::token('Ana'))->getJson('v1/backoffice/prospectos')->assertUnauthorized();
    $this->withToken(entrarAlEquipo()->json('token'))->getJson('v1/sesion')->assertUnauthorized();
    $this->postJson('v1/sesion', ['correo' => 'geral@ejemplo.com', 'contrasena' => CLAVE_DEL_EQUIPO])->assertUnauthorized();
    expect(fn () => AccesoInterno::invitar('Ana', Entrada::correo('Ana')))->toThrow('correo_en_uso');
});

it('un enlace nuevo anula el anterior y sirve una sola vez', function () {
    $viejo = AccesoInterno::invitar('Geral', 'geral@ejemplo.com');
    $nuevo = AccesoInterno::invitar('Geral', 'geral@ejemplo.com');
    $usar = fn (string $enlace) => $this->postJson('v1/backoffice/acceso/contrasena', ['enlace' => $enlace, 'contrasena' => 'clave-distinta-2']);

    $usar($viejo)->assertUnprocessable();
    $usar($nuevo)->assertNoContent();
    $usar($nuevo)->assertUnprocessable();
    entrarAlEquipo()->assertUnauthorized();
    entrarAlEquipo('clave-distinta-2')->assertCreated();
});

it('sin sesión del equipo la base no muestra interesados ni borradores', function () {
    $id = idDePagina();
    $this->postJson('v1/prospectos', ['nombre' => 'Rosa', 'telefono' => '987654321', 'origen' => 'contacto', 'consentimiento_contacto' => true])->assertStatus(202);

    foreach (['prospecto', 'sitio_documento', 'sitio_cambio'] as $tabla) {
        expect(DB::table($tabla)->count())->toBe(0)
            ->and(EquipoInterno::ejecutar(fn () => DB::table($tabla)->count()))->toBe(1);
    }
    expect(Documento::query()->whereKey($id)->update(['titulo' => 'Robado']))->toBe(0);
});

it('atiende a un interesado y guarda cada paso', function () {
    $this->postJson('v1/prospectos', ['nombre' => 'Rosa', 'telefono' => '987654321', 'origen' => 'contacto', 'consentimiento_contacto' => true])->assertStatus(202);
    $id = comoEquipo('GET', 'prospectos?q=rosa')->assertOk()->json('datos.0.id');

    comoEquipo('PATCH', "prospectos/$id", ['estado' => 'perdido'])->assertUnprocessable();
    comoEquipo('PATCH', "prospectos/$id", ['estado' => 'contactado', 'nota' => 'Llamar el lunes', 'proximo_contacto' => '2027-01-04'])
        ->assertOk()->assertJson(['estado' => 'contactado', 'proximo_contacto' => '2027-01-04', 'notas' => [['autor' => 'Geral', 'texto' => 'Llamar el lunes', 'estado_nuevo' => 'contactado']]]);
    comoEquipo('PATCH', "prospectos/$id", ['estado' => 'perdido', 'motivo_perdida' => 'precio'])->assertOk();
    comoEquipo('PATCH', "prospectos/$id", ['estado' => 'demo'])->assertOk()->assertJson(['motivo_perdida' => null]);
    comoEquipo('GET', 'prospectos?estado=nuevo')->assertJsonCount(0, 'datos');
});

it('el público ve lo publicado y no los cambios sin publicar', function () {
    $id = idDePagina();
    $publico = fn () => $this->getJson('v1/sitio')->assertOk()->json('paginas');

    expect($publico())->toBe([]);
    comoEquipo('POST', "sitio/$id/estado", ['accion' => 'publicar'])->assertOk()->assertJson(['estado' => 'publicado']);
    comoEquipo('PATCH', "sitio/$id", ['contenido' => ['secciones' => [['tipo' => 'texto', 'cuerpo' => 'Nuevo']]]])->assertOk()->assertJson(['estado' => 'con_cambios']);
    expect($publico())->toHaveCount(1)->and($publico()[0]['contenido']['secciones'][0]['titulo'])->toBe('Hola');

    comoEquipo('POST', "sitio/$id/estado", ['accion' => 'archivar'])->assertUnprocessable();
    comoEquipo('POST', "sitio/$id/estado", ['accion' => 'archivar', 'motivo' => 'Terminó la campaña'])->assertOk()->assertJson(['estado' => 'archivado']);
    expect($publico())->toBe([]);
    comoEquipo('POST', "sitio/$id/estado", ['accion' => 'publicar'])->assertUnprocessable();
    comoEquipo('POST', "sitio/$id/estado", ['accion' => 'recuperar'])->assertOk()->assertJson(['estado' => 'borrador']);
    expect(array_column(comoEquipo('GET', "sitio/$id")->json('historial'), 'accion'))->toBe(['recuperar', 'archivar', 'guardar', 'publicar', 'crear']);
});

it('publica artículos y no muestra los que siguen en borrador', function () {
    $id = crearPagina(['tipo' => 'articulo', 'ruta' => '/tres-mermas', 'contenido' => ['resumen' => 'Corto', 'secciones' => [['tipo' => 'texto', 'cuerpo' => 'Largo']]]])->json('id');
    $this->getJson('v1/sitio/articulos/tres-mermas')->assertNotFound();
    comoEquipo('POST', "sitio/$id/estado", ['accion' => 'publicar'])->assertOk();

    $this->getJson('v1/sitio/articulos/tres-mermas')->assertOk()->assertJsonPath('contenido.secciones.0.cuerpo', 'Largo');
    expect($this->getJson('v1/sitio')->json('articulos.0.contenido'))->toBe(['resumen' => 'Corto']);
});

it('rechaza contenido que no sirve', function (array $cambios, string $campo) {
    crearPagina($cambios)->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
})->with([
    'enlace con código' => [['contenido' => ['secciones' => [['tipo' => 'llamado', 'botones' => [['texto' => 'X', 'destino' => 'javascript:alert(1)']]]]]], 'contenido'],
    'enlace a otro sitio disfrazado' => [['contenido' => ['secciones' => [['tipo' => 'llamado', 'botones' => [['texto' => 'X', 'destino' => '//otro.com']]]]]], 'contenido'],
    'imagen que no es imagen' => [['contenido' => ['secciones' => [['tipo' => 'imagen', 'imagen' => 'data:text/html;base64,AAAA']]]], 'contenido'],
    'sección desconocida' => [['contenido' => ['secciones' => [['tipo' => 'magia']]]], 'contenido'],
    'dirección con mayúsculas' => [['ruta' => '/Promos'], 'ruta'],
]);

it('no repite direcciones', function () {
    crearPagina()->assertCreated();
    crearPagina()->assertConflict();
});

it('carga el sitio inicial una sola vez y protege el inicio', function () {
    $this->artisan('sitio:cargar')->assertSuccessful();
    $this->artisan('sitio:cargar')->expectsOutput('El sitio ya estaba cargado.')->assertSuccessful();

    $sitio = $this->getJson('v1/sitio')->assertOk()->json();
    expect($sitio['ajustes']['menu'])->not->toBeEmpty()
        ->and(array_column($sitio['paginas'], 'ruta'))->toContain('/', '/precios', '/legal/privacidad');
    $inicio = collect(comoEquipo('GET', 'sitio')->json('datos'))->firstWhere('ruta', '/');
    comoEquipo('POST', "sitio/{$inicio['id']}/estado", ['accion' => 'retirar'])->assertUnprocessable();
    comoEquipo('PATCH', "sitio/{$inicio['id']}", ['ruta' => '/otra'])->assertUnprocessable();
});

it('invita al equipo desde la consola', function () {
    $this->artisan('equipo:invitar', ['nombre' => 'Luis', 'correo' => 'malo'])->assertFailed();
    $this->artisan('equipo:invitar', ['nombre' => 'Luis', 'correo' => 'luis@ejemplo.com'])->expectsOutputToContain('/crear-contrasena#')->assertSuccessful();
});
