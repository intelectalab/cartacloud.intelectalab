<?php

use Core\Auth\Interno\AccesoInterno;
use Illuminate\Support\Facades\DB;
use Tests\Interno\Equipo;

beforeEach(fn () => Equipo::preparar());

it('sin el segundo paso solo deja activarlo', function () {
    $token = Equipo::entrar()->assertCreated()->json('token');

    $this->withToken($token)->getJson('v1/backoffice/sesion')->assertOk()->assertJson(['segundo_factor' => false, 'exige_segundo_factor' => true]);
    foreach (['prospectos', 'empresas', 'equipo', 'ia', 'numeros', 'alertas', 'feriados', 'sitio'] as $uri) {
        $this->withToken($token)->getJson("v1/backoffice/$uri")->assertForbidden()->assertJsonPath('codigo', 'falta_activar_segundo_factor');
    }
});

it('pide el código al entrar y no acepta el mismo dos veces', function () {
    Equipo::token();

    Equipo::entrar()->assertUnauthorized()->assertJsonPath('codigo', 'falta_segundo_factor');
    Equipo::entrar(['codigo' => Equipo::codigo()])->assertUnauthorized()->assertJsonPath('codigo', 'credenciales_invalidas');
    Equipo::entrar(['codigo' => Equipo::codigo(1)])->assertCreated();
});

it('invita, suspende con motivo y vuelve a activar a una persona', function () {
    $direccion = Equipo::pide('POST', 'equipo', ['nombre' => 'Luis', 'correo' => 'luis@ejemplo.com'])->assertCreated()->json('direccion');
    AccesoInterno::crearContrasena(str($direccion)->after('#')->value(), Equipo::CLAVE);
    $sesion = $this->postJson('v1/backoffice/sesion', ['correo' => 'luis@ejemplo.com', 'contrasena' => Equipo::CLAVE])->assertCreated()->json('token');
    $luis = collect(Equipo::pide('GET', 'equipo')->assertOk()->json('datos'))->firstWhere('nombre', 'Luis');
    expect($luis)->toMatchArray(['estado' => 'activa', 'segundo_factor' => false, 'es_propia' => false]);

    Equipo::pide('POST', "equipo/{$luis['id']}/suspension")->assertUnprocessable();
    Equipo::pide('POST', "equipo/{$luis['id']}/suspension", ['motivo' => 'Dejó el equipo'])->assertNoContent();
    $this->withToken($sesion)->getJson('v1/backoffice/sesion')->assertUnauthorized();
    Equipo::pide('POST', "equipo/{$luis['id']}/reactivacion")->assertNoContent();
    expect(DB::table('nucleo.operador_accion')->where('objeto', "operador:{$luis['id']}")->pluck('accion')->all())->toContain('equipo.invitar', 'equipo.suspender', 'equipo.reactivar');
});

it('nadie se suspende a sí mismo', function () {
    $yo = Equipo::pide('GET', 'sesion')->json('id');

    Equipo::pide('POST', "equipo/$yo/suspension", ['motivo' => 'x'])->assertConflict();
});

it('un enlace nuevo quita el segundo paso de quien perdió su teléfono', function () {
    Equipo::token();
    AccesoInterno::crearContrasena(AccesoInterno::invitar('Geral', 'geral@ejemplo.com'), Equipo::CLAVE);

    Equipo::entrar()->assertCreated();
});
