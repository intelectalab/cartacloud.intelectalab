<?php

use Tests\Arquitectura\ClasesDelCodigo;
use Tests\Arquitectura\ReglasDeValidacion;

function validacionesIncorrectas(string $codigo): array
{
    return ReglasDeValidacion::incumplimientos("<?php\nuse Illuminate\Validation\Rule;\nuse Illuminate\Support\Facades\Validator;\n$codigo");
}

it('las validaciones del código son estrictas y tienen mensaje en español', function () {
    expect(ReglasDeValidacion::enCarpetas(ClasesDelCodigo::carpetasReales()))->toBe([]);
});

it('rechaza el ejemplo que lo incumple', function () {
    expect(ReglasDeValidacion::enCarpetas([base_path('tests/Violaciones/Validacion')]))->toBe([
        'ValidaSinRigor.php:14 usa integer sin :strict',
        'ValidaSinRigor.php:15 usa hex_color, que no tiene mensaje en español',
        'ValidaSinRigor.php:23 usa integer sin :strict',
    ]);
});

it('rechaza', function (string $codigo, string $motivo) {
    expect(validacionesIncorrectas($codigo))->toBe(["4 $motivo"]);
})->with([
    'texto con varias reglas' => ['$p->validate(["a" => "required|integer|min:1"]);', 'usa integer sin :strict'],
    'lista de reglas' => ['$p->validate(["a" => ["required", "integer"]]);', 'usa integer sin :strict'],
    'nombre corto' => ['$p->validate(["a" => "int"]);', 'usa integer sin :strict'],
    'con la fachada' => ['Validator::make($datos, ["a" => "integer"]);', 'usa integer sin :strict'],
    'con la ayuda global' => ['validator($datos, ["a" => "integer"]);', 'usa integer sin :strict'],
    'regla sin mensaje' => ['$p->validate(["a" => "hex_color"]);', 'usa hex_color, que no tiene mensaje en español'],
    'regla con datos' => ['$p->validate(["a" => ["mimes:".$tipos]]);', 'usa mimes, que no tiene mensaje en español'],
    'regla con clase Rule' => ['$p->validate(["a" => [Rule::unique("local")]]);', 'usa unique, que no tiene mensaje en español'],
    'reglas en una variable' => ['$p->validate($reglas);', 'recibe reglas que no se pueden revisar'],
    'regla en una variable' => ['$p->validate(["a" => $regla]);', 'recibe reglas que no se pueden revisar'],
]);

it('acepta', function (string $codigo) {
    expect(validacionesIncorrectas($codigo))->toBe([]);
})->with([
    '$p->validate(["a" => "required|integer:strict|max:5", "b.*" => ["nullable", "string"]]);',
    '$p->validate(["a" => ["sometimes", "bail", Rule::in([1, 2]), new ReglaPropia]]);',
    '$casts = ["precio_cent" => "integer"];',
    '$otra->revisar(["a" => "integer"]);',
]);
