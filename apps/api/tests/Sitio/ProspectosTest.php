<?php

use Core\Auth\Interno\EquipoInterno;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

function dejarDatos(array $cambios = []): TestResponse
{
    return test()->postJson('v1/prospectos', [
        'nombre' => 'Rosa Quispe', 'telefono' => '987654321', 'origen' => 'contacto', 'consentimiento_contacto' => true, ...$cambios,
    ]);
}

function prospectosGuardados(): array
{
    return EquipoInterno::ejecutar(fn () => DB::table('prospecto')->get()->all());
}

it('guarda a un interesado con sus permisos por separado y sin devolver sus datos', function () {
    dejarDatos(['local_nombre' => 'El Sabor', 'locales' => '2-4', 'plan_interes' => 'cadena', 'pagina_origen' => '/precios.html'])
        ->assertStatus(202)->assertExactJson(['recibido' => true]);

    expect(prospectosGuardados())->toHaveCount(1)
        ->and((array) prospectosGuardados()[0])->toMatchArray([
            'nombre' => 'Rosa Quispe', 'telefono' => '987654321', 'locales' => '2-4', 'plan_interes' => 'cadena', 'estado' => 'nuevo',
            'consentimiento_contacto' => true, 'consentimiento_marketing' => false,
        ]);
});

it('rechaza datos que no sirven', function (array $cambios, string $campo) {
    dejarDatos($cambios)->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
    expect(prospectosGuardados())->toBe([]);
})->with([
    'sin nombre' => [['nombre' => ''], 'nombre'],
    'teléfono corto' => [['telefono' => '98765'], 'telefono'],
    'sin aceptar el contacto' => [['consentimiento_contacto' => false], 'consentimiento_contacto'],
    'plan demasiado largo' => [['plan_interes' => str_repeat('a', 61)], 'plan_interes'],
    'correo incompleto' => [['correo' => 'rosa@'], 'correo'],
]);

it('descarta en silencio lo que llena un programa', function () {
    dejarDatos(['sitio_web' => 'https://ejemplo.com'])->assertStatus(202);
    expect(prospectosGuardados())->toBe([]);
});

it('frena los envíos seguidos desde la misma dirección', function () {
    config(['sitio.envios_por_hora' => 2]);
    dejarDatos()->assertStatus(202);
    dejarDatos()->assertStatus(202);
    dejarDatos()->assertStatus(429)->assertHeader('Retry-After');
    expect(prospectosGuardados())->toHaveCount(2);
});
