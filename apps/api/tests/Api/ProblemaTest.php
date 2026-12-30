<?php

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\Request;
use Tests\Api\CodigoDeEjemplo;

const CODIGOS_PUBLICADOS = [
    'peticion_mal_formada' => 400,
    'falta_clave_de_operacion' => 400,
    'no_autorizado' => 401,
    'sin_capacidad' => 403,
    'no_encontrado' => 404,
    'metodo_no_permitido' => 405,
    'ya_existe' => 409,
    'operacion_en_curso' => 409,
    'clave_vencida' => 409,
    'contenido_muy_grande' => 413,
    'datos_invalidos' => 422,
    'relacion_invalida' => 422,
    'cursor_invalido' => 422,
    'clave_reutilizada' => 422,
    'demasiados_intentos' => 429,
    'error_interno' => 500,
    'servicio_no_disponible' => 503,
];

it('los códigos publicados y sus estados no cambian', function () {
    $actuales = [];
    foreach (CodigoDeError::cases() as $codigo) {
        $actuales[$codigo->value] = $codigo->estado();
    }

    expect($actuales)->toBe(CODIGOS_PUBLICADOS);
});

it('responde con el formato acordado', function () {
    $respuesta = Problema::de(CodigoDeError::DatosInvalidos, ['precio_cent' => 'x'])->toResponse(new Request);

    expect($respuesta->getStatusCode())->toBe(422)
        ->and($respuesta->headers->get('Content-Type'))->toBe('application/problem+json')
        ->and(json_decode($respuesta->getContent(), true))->toBe([
            'type' => 'urn:cartacloud:error:datos_invalidos',
            'title' => 'Datos inválidos',
            'status' => 422,
            'codigo' => 'datos_invalidos',
            'detalle' => 'Revisa los campos marcados y vuelve a intentarlo.',
            'campos' => ['precio_cent' => 'x'],
        ]);
});

it('omite campos cuando no hay ninguno', function () {
    $respuesta = Problema::de(CodigoDeError::NoEncontrado)->toResponse(new Request);

    expect(json_decode($respuesta->getContent(), true))->toHaveKeys(['type', 'title', 'status', 'codigo', 'detalle'])
        ->not->toHaveKey('campos');
});

it('un módulo usa su propio código y agrega datos', function () {
    $problema = new Problema(CodigoDeEjemplo::ColaPendiente, 409, 'Cola pendiente', 'Espera.', adicionales: ['cola_pendiente' => 3]);
    $contenido = json_decode($problema->toResponse(new Request)->getContent(), true);

    expect($contenido)->toMatchArray(['codigo' => 'cola_pendiente', 'status' => 409, 'cola_pendiente' => 3]);
});

it('los datos adicionales no reemplazan el formato', function (string $campo) {
    expect(fn () => Problema::de(CodigoDeError::YaExiste, adicionales: [$campo => 1]))->toThrow(InvalidArgumentException::class);
})->with(['type', 'title', 'status', 'codigo', 'detalle', 'campos']);

it('todo título y detalle dice qué pasó, sin números de error', function () {
    foreach (CodigoDeError::cases() as $codigo) {
        expect($codigo->titulo())->not->toBe('')
            ->and($codigo->detalle())->not->toBe('')
            ->and($codigo->titulo().$codigo->detalle())->not->toMatch('/error [45]/i');
    }
});
