<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pos\Domain\IA\Anonimizador;
use Pos\Domain\IA\PeticionAnonima;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\FalloDelProveedor;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Pos\Infrastructure\IA\OpenAi;
use Pos\Infrastructure\IA\RespuestaDelProveedor;
use Tests\IA\Servidor\Ia;

beforeEach(fn () => Http::preventStrayRequests());

function pedirAOpenAi(): RespuestaDelProveedor
{
    return new OpenAi()->responder(
        PeticionAnonima::desde(Ia::consulta('Llama al 987654321'), new Anonimizador), new Clave(Ia::CLAVE), ModeloDeIa::vigente('openai'), 20,
    );
}

function fallaDeOpenAi(): ?FalloDelProveedor
{
    try {
        pedirAOpenAi();
    } catch (FalloDelProveedor $falla) {
        return $falla;
    }

    return null;
}

function cuerpoDeOpenAi(array $contenido, string $estado = 'completed'): array
{
    return [
        'status' => $estado, 'error' => null,
        'output' => [['type' => 'reasoning', 'summary' => []], ['type' => 'message', 'role' => 'assistant', 'content' => $contenido]],
        'usage' => ['input_tokens' => 36, 'output_tokens' => 87, 'total_tokens' => 123],
    ];
}

it('envía lo anonimizado, con esquema estricto y sin conservar ni usar caché', function () {
    Http::fake(['*' => Http::response(cuerpoDeOpenAi([['type' => 'output_text', 'text' => '{"texto":'], ['type' => 'output_text', 'text' => '"a"}']]))]);

    $respuesta = pedirAOpenAi();

    expect($respuesta->texto)->toBe('{"texto":"a"}')
        ->and([$respuesta->uso->entrada, $respuesta->uso->salida, $respuesta->motivo])->toBe([36, 87, null]);
    Http::assertSentCount(1);
    Http::assertSent(function (Request $peticion) {
        expect($peticion->url())->toBe('https://api.openai.com/v1/responses')
            ->and($peticion->header('Authorization'))->toBe(['Bearer '.Ia::CLAVE])
            ->and($peticion->data())->toBe([
                'model' => 'gpt-6-luna',
                'instructions' => 'Repite el texto.',
                'input' => 'Llama al [TEL_1]',
                'text' => ['format' => ['type' => 'json_schema', 'name' => 'respuesta', 'strict' => true, 'schema' => Ia::consulta()->esquema->definicion]],
                'reasoning' => ['effort' => 'none'],
                'max_output_tokens' => 1000,
                'store' => false,
                'prompt_cache_options' => ['mode' => 'explicit'],
            ]);

        return true;
    });
});

it('reconoce una respuesta cortada y una negativa', function (array $cuerpo, MotivoDeFallo $motivo) {
    Http::fake(['*' => Http::response($cuerpo)]);
    $respuesta = pedirAOpenAi();

    expect($respuesta->motivo)->toBe($motivo)->and($respuesta->texto)->toBeNull()->and($respuesta->uso->entrada)->toBe(36);
})->with([
    'cortada' => [fn () => cuerpoDeOpenAi([['type' => 'output_text', 'text' => '{"tex']], 'incomplete'), MotivoDeFallo::Incompleta],
    'negativa' => [fn () => cuerpoDeOpenAi([['type' => 'refusal', 'refusal' => 'No puedo']]), MotivoDeFallo::Negativa],
]);

it('traduce cada error', function (int $estado, array $error, MotivoDeFallo $motivo) {
    Http::fake(['*' => Http::response(['error' => $error], $estado)]);

    expect(fallaDeOpenAi()?->motivo)->toBe($motivo);
})->with([
    [401, ['code' => 'invalid_api_key'], MotivoDeFallo::ClaveRechazada],
    [403, [], MotivoDeFallo::ClaveRechazada],
    [404, ['code' => 'model_not_found'], MotivoDeFallo::ModeloNoDisponible],
    [429, ['code' => 'rate_limit_exceeded'], MotivoDeFallo::DemasiadasPeticiones],
    [429, ['code' => 'slow_down'], MotivoDeFallo::DemasiadasPeticiones],
    [429, ['code' => 'credit_balance_exhausted'], MotivoDeFallo::SinSaldo],
    [429, ['code' => 'insufficient_quota'], MotivoDeFallo::SinSaldo],
    [429, ['code' => 'project_spend_limit_exceeded'], MotivoDeFallo::SinSaldo],
    [429, ['code' => 'organization_usage_limit_exceeded'], MotivoDeFallo::SinSaldo],
    [400, ['code' => 'invalid_request_error'], MotivoDeFallo::PeticionRechazada],
    [500, [], MotivoDeFallo::NoDisponible],
    [503, ['code' => 'server_is_overloaded'], MotivoDeFallo::NoDisponible],
]);

it('lee cuánto pide esperar', function (array $cabeceras, ?int $espera) {
    $this->travelTo('2026-12-31 12:00:00');
    Http::fake(['*' => Http::response([], 429, $cabeceras)]);

    expect(fallaDeOpenAi()?->esperaMs)->toBe($espera);
})->with([
    [['retry-after-ms' => '1500', 'Retry-After' => '9'], 1500],
    [['Retry-After' => '3'], 3000],
    [['Retry-After' => 'Thu, 31 Dec 2026 12:00:05 GMT'], 5000],
    [['Retry-After' => 'pronto'], null],
    [[], null],
]);

it('distingue el tiempo agotado de la falta de conexión', function (string $mensaje, MotivoDeFallo $motivo) {
    Http::fake(['*' => fn () => throw new ConnectionException($mensaje)]);

    expect(fallaDeOpenAi()?->motivo)->toBe($motivo);
})->with([
    ['cURL error 28: Operation timed out after 20000 milliseconds with 0 bytes received', MotivoDeFallo::Tiempo],
    ['cURL error 6: Could not resolve host', MotivoDeFallo::SinConexion],
]);

it('la falla no lleva la clave ni el cuerpo de la respuesta', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'invalid_api_key', 'message' => 'Incorrect API key: '.Ia::CLAVE]], 401)]);
    $falla = fallaDeOpenAi();

    expect((string) $falla)->not->toContain(Ia::CLAVE)->and($falla?->getPrevious())->toBeNull();
});

it('una respuesta con otra forma se trata como inválida', function (mixed $cuerpo) {
    Http::fake(['*' => Http::response($cuerpo)]);

    expect(fallaDeOpenAi()?->motivo)->toBe(MotivoDeFallo::RespuestaInvalida);
})->with(['texto suelto', [['status' => 'completed']], [['status' => 'failed', 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]]]);
