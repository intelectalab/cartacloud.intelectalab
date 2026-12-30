<?php

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;

function camposRechazados(array $reglas, array $datos): ?array
{
    enLaApi(fn () => Route::post('validar', fn (Request $peticion) => ['datos' => $peticion->validate($reglas)]));

    return test()->postJson('v1/validar', $datos)->json('campos');
}

it('cada regla tiene un mensaje en español', function (string $regla, mixed $valor) {
    $mensaje = camposRechazados(['dato' => $regla], ['dato' => value($valor)])['dato'];

    expect($mensaje)->not->toContain('validation.')->not->toContain(':')
        ->not->toMatch('/\b(the|field|must|be|is|required|valid|than|least)\b/i')
        ->toMatch('/^(Escribe|Elige|Indica|Agrega|Reduce)\b.*\.$/');
})->with([
    'required' => ['required', ''],
    'integer:strict' => ['integer:strict', 'x'],
    'string' => ['string', 5],
    'max de texto' => ['string|max:3', 'cuatro'],
    'max de número' => ['integer:strict|max:3', 4],
    'max de lista' => ['array|max:1', [1, 2]],
    'max de archivo' => ['file|max:3', fn () => UploadedFile::fake()->create('foto.jpg', 4)],
    'min de archivo' => ['file|min:3', fn () => UploadedFile::fake()->create('foto.jpg', 2)],
    'min de texto' => ['string|min:3', 'ab'],
    'min de número' => ['integer:strict|min:3', 2],
    'min de lista' => ['array|min:2', [1]],
    'date' => ['date', 'ayer no'],
    'uuid' => ['uuid', 'x'],
    'email' => ['email', 'x'],
    'array' => ['array', 'x'],
    'boolean' => ['boolean', 'x'],
    'in' => ['in:a,b', 'c'],
]);

it('un precio solo acepta números enteros', function (mixed $valor, bool $valido) {
    expect(camposRechazados(['precio_cent' => 'required|integer:strict'], ['precio_cent' => $valor]) === null)->toBe($valido);
})->with([['21', false], [21.5, false], [true, false], [21, true]]);

it('nombra el campo dentro de una lista', function () {
    $campos = camposRechazados(['lineas.*.precio_cent' => 'integer:strict'], ['lineas' => [['precio_cent' => '21']]]);

    expect(array_keys($campos))->toBe(['lineas.0.precio_cent']);
});
