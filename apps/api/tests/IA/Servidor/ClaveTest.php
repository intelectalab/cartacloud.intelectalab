<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\ClaveMalEscrita;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Tests\IA\Servidor\Ia;

function filasDeClave(): array
{
    return DB::table('nucleo.ia_clave')->orderBy('id')->get()->all();
}

function escribirClave(?string $clave = Ia::CLAVE)
{
    return test()->artisan('ia:guardar-clave')->expectsQuestion('Clave de OpenAI (no se verá mientras la escribes)', $clave);
}

it('guarda la clave cifrada después de probarla', function () {
    $falsa = Ia::falsa()->contesta('{"listo":true}');

    escribirClave()->expectsOutputToContain('La clave funciona y quedó guardada')->doesntExpectOutputToContain(Ia::CLAVE)->assertSuccessful();

    [$fila] = filasDeClave();
    expect($falsa->claves)->toBe([Ia::CLAVE])
        ->and($fila->clave)->not->toContain(Ia::CLAVE)
        ->and(Crypt::decryptString($fila->clave))->toBe(Ia::CLAVE)
        ->and(ClaveGuardada::vigente('openai')?->revelar())->toBe(Ia::CLAVE);
});

it('no guarda una clave que no funciona y explica qué hacer', function (MotivoDeFallo $motivo, string $aviso) {
    Ia::falsa()->falla($motivo);

    escribirClave()->expectsOutputToContain($aviso)->doesntExpectOutputToContain(Ia::CLAVE)->assertFailed();
    expect(filasDeClave())->toBe([]);
})->with([
    [MotivoDeFallo::ClaveRechazada, 'OpenAI no aceptó la clave'],
    [MotivoDeFallo::SinSaldo, 'no tiene saldo'],
    [MotivoDeFallo::ModeloNoDisponible, 'no tiene acceso al modelo'],
    [MotivoDeFallo::SinConexion, 'No se pudo comprobar'],
    [MotivoDeFallo::Tiempo, 'No se pudo comprobar'],
]);

it('si la clave nueva falla, la anterior sigue vigente', function () {
    Ia::guardarClave();
    Ia::falsa()->falla(MotivoDeFallo::ClaveRechazada);

    escribirClave('otra-clave-ficticia-para-pruebas-456')->assertFailed();
    expect(ClaveGuardada::vigente('openai')?->revelar())->toBe(Ia::CLAVE);
});

it('al reemplazarla queda la fecha de la anterior, pero no su contenido', function () {
    Ia::guardarClave();
    Ia::guardarClave('otra-clave-ficticia-para-pruebas-456');

    [$anterior, $vigente] = filasDeClave();
    expect($anterior->clave)->toBeNull()
        ->and($anterior->retirada_en)->not->toBeNull()
        ->and($vigente->retirada_en)->toBeNull()
        ->and(ClaveGuardada::vigente('openai')?->revelar())->toBe('otra-clave-ficticia-para-pruebas-456');
});

it('rechaza una clave vacía o mal copiada sin llamar a OpenAI', function (?string $clave) {
    $falsa = Ia::falsa();

    escribirClave($clave)->expectsOutputToContain('no parece completa')->assertFailed();
    expect($falsa->recibidas)->toBe([]);
})->with([null, '', 'corta', "clave-con-salto\nde-linea-123456", 'clave con espacios internos 123']);

it('el comando no acepta la clave como argumento', function () {
    $definicion = Artisan::all()['ia:guardar-clave']->getDefinition();

    expect($definicion->getArguments())->toBe([])
        ->and(array_diff(array_keys($definicion->getOptions()), array_keys(Artisan::all()['migrate:status']->getApplication()->getDefinition()->getOptions())))->toBe([]);
});

it('la clave no se muestra ni se guarda por accidente', function () {
    $clave = new Clave(Ia::CLAVE);

    expect(print_r($clave, true).json_encode($clave).var_export(new ArrayObject, true))->not->toContain(Ia::CLAVE)
        ->and(fn () => serialize($clave))->toThrow(ClaveMalEscrita::class)
        ->and(new ClaveGuardada(['clave' => Ia::CLAVE])->toArray())->not->toHaveKey('clave');
});

it('una clave cifrada con otra llave cuenta como faltante y se avisa', function () {
    Exceptions::fake();
    DB::table('nucleo.ia_clave')->insert(['proveedor' => 'openai', 'clave' => 'ilegible']);

    expect(ClaveGuardada::vigente('openai'))->toBeNull();
    Exceptions::assertReported(DecryptException::class);
});

it('la aplicación no puede borrar claves ni reescribir modelos y topes', function () {
    $puede = fn (string $tabla, string $permiso) => DB::scalar('select has_table_privilege(?, ?, ?)', ['cartacloud_app', "nucleo.$tabla", $permiso]);

    expect($puede('ia_clave', 'DELETE'))->toBeFalse()
        ->and($puede('ia_modelo', 'UPDATE'))->toBeFalse()
        ->and($puede('ia_tope_plan', 'UPDATE'))->toBeFalse()
        ->and($puede('ia_tope_plan', 'DELETE'))->toBeFalse();
});
