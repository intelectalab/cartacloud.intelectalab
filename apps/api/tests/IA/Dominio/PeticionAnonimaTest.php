<?php

use Pos\Domain\IA\Anonimizador;
use Pos\Domain\IA\Consulta;
use Pos\Domain\IA\EsquemaEstricto;
use Pos\Domain\IA\EsquemaInvalido;
use Pos\Domain\IA\PeticionAnonima;

function esquemaDe(array $propiedades): EsquemaEstricto
{
    return new EsquemaEstricto([
        'type' => 'object', 'properties' => $propiedades,
        'required' => array_keys($propiedades), 'additionalProperties' => false,
    ]);
}

it('oculta las instrucciones, el texto y el esquema', function () {
    $peticion = PeticionAnonima::desde(new Consulta(
        funcion: 'prueba',
        instrucciones: 'Responde a ana@correo.pe',
        texto: 'Mi celular es 987654321',
        esquema: esquemaDe(['contacto' => ['type' => 'string', 'enum' => ['987654321', 'ninguno']]]),
        personas: [],
    ), new Anonimizador);

    expect($peticion->instrucciones)->toBe('Responde a [CORREO_1]')
        ->and($peticion->texto)->toBe('Mi celular es [TEL_1]')
        ->and($peticion->esquema->definicion['properties']['contacto']['enum'])->toBe(['[TEL_1]', 'ninguno']);
});

it('solo se puede crear pasando por el anonimizador', function () {
    $clase = new ReflectionClass(PeticionAnonima::class);
    $publicos = array_map(fn (ReflectionMethod $metodo) => $metodo->getName(), $clase->getMethods(ReflectionMethod::IS_PUBLIC));

    expect($clase->getConstructor()->isPrivate())->toBeTrue()
        ->and($publicos)->toBe(['desde'])
        ->and($clase->isFinal() && $clase->isReadOnly())->toBeTrue();
});

it('exige un esquema estricto en todos los niveles', function (array $definicion) {
    new EsquemaEstricto($definicion);
})->with([
    'la raíz no es un objeto' => [['type' => 'string']],
    'admite campos de más' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a']]],
    'deja un campo opcional' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => [], 'additionalProperties' => false]],
    'un objeto interno es abierto' => [['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => []]]], 'required' => ['a'], 'additionalProperties' => false]],
    'usa una palabra que no se comprueba' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'pattern' => '^a']], 'required' => ['a'], 'additionalProperties' => false]],
])->throws(EsquemaInvalido::class);

it('acepta solo la respuesta que cumple el esquema', function (mixed $respuesta, bool $cumple) {
    $esquema = esquemaDe([
        'plato' => ['type' => 'integer', 'enum' => [1, 2]],
        'nota' => ['type' => ['string', 'null']],
        'precios' => ['type' => 'array', 'items' => ['type' => 'number']],
    ]);

    expect($esquema->cumple($respuesta))->toBe($cumple);
})->with([
    'correcta' => [['plato' => 1, 'nota' => null, 'precios' => [1, 2.5]], true],
    'plato que no existe' => [['plato' => 3, 'nota' => null, 'precios' => []], false],
    'falta un campo' => [['plato' => 1, 'nota' => null], false],
    'sobra un campo' => [['plato' => 1, 'nota' => null, 'precios' => [], 'x' => 1], false],
    'tipo distinto' => [['plato' => 1, 'nota' => 5, 'precios' => []], false],
    'lista mal formada' => [['plato' => 1, 'nota' => 'a', 'precios' => ['b' => 1]], false],
    'no es un objeto' => ['hola', false],
]);
