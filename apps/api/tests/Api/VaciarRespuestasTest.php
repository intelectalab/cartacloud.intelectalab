<?php

use Core\Api\OperacionEnLinea;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Aislamiento\EmpresaDePrueba;

conDosEmpresas();
beforeEach(fn () => $this->clave = (string) Str::uuid());

function operacionDeHace(EmpresaDePrueba $empresa, string $tiempo, ?string $clave = null): int
{
    return Tenancy::ejecutarComo($empresa->id, fn () => DB::table('operacion_en_linea')->insertGetId([
        'tenant_id' => $empresa->id, 'clave' => $clave ?? (string) Str::uuid(), 'huella' => str_repeat('0', 64),
        'estado_http' => 201, 'respuesta' => '{"id":1}', 'creado_en' => DB::raw("now() - interval '$tiempo'"),
    ]));
}

function operacion(EmpresaDePrueba $empresa, int $id): OperacionEnLinea
{
    return Tenancy::ejecutarComo($empresa->id, fn () => OperacionEnLinea::findOrFail($id));
}

it('conserva la respuesta 7 días y después la vacía sin eliminar la operación', function () {
    $reciente = operacionDeHace($this->a, '6 days 23 hours');
    $antigua = operacionDeHace($this->a, '7 days 1 minute', $this->clave);

    $this->artisan('api:vaciar-respuestas')->expectsOutputToContain('Respuestas vaciadas: 1')->assertSuccessful()->run();

    expect(operacion($this->a, $reciente))->respuesta->toBe('{"id":1}')->respuesta_borrada_en->toBeNull()
        ->and(operacion($this->a, $antigua))->respuesta->toBeNull()->respuesta_borrada_en->not->toBeNull()
        ->clave->toBe($this->clave);
});

it('el reintento de una operación vaciada responde clave_vencida y no crea nada', function () {
    rutaProtegida(fn () => ['id' => crearLocal(request())->id]);
    enviar()->assertOk();
    Tenancy::ejecutarComo($this->a->id, fn () => DB::update("update operacion_en_linea set creado_en = now() - interval '8 days'"));
    $this->artisan('api:vaciar-respuestas')->assertSuccessful()->run();

    enviar()->assertConflict()->assertJsonPath('codigo', 'clave_vencida');
    enviar(['nombre' => 'Otro'])->assertUnprocessable()->assertJsonPath('codigo', 'clave_reutilizada');
    expect(guardados($this->a))->toBe([1, 1]);
});

it('trabaja en todas las empresas o solo en la indicada', function (array $opciones, bool $vaciaA) {
    $deA = operacionDeHace($this->a, '8 days');
    $deB = operacionDeHace($this->b, '8 days');
    $opciones = array_map(fn (string $dato) => (string) $this->$dato->id, $opciones);

    $this->artisan('api:vaciar-respuestas', $opciones)->assertSuccessful()->run();

    expect(operacion($this->a, $deA)->respuesta === null)->toBe($vaciaA)
        ->and(operacion($this->b, $deB)->respuesta)->toBeNull();
})->with(['todas' => [[], true], 'solo B' => [['--tenant' => 'b'], false]]);

it('repetirlo no cambia la fecha anotada', function () {
    $id = operacionDeHace($this->a, '30 days');
    $this->artisan('api:vaciar-respuestas')->run();
    Tenancy::ejecutarComo($this->a->id, fn () => DB::update("update operacion_en_linea set respuesta_borrada_en = '2026-12-01 00:00:00+00'"));

    $this->artisan('api:vaciar-respuestas')->expectsOutputToContain('Respuestas vaciadas: 0')->run();

    expect(operacion($this->a, $id)->respuesta_borrada_en)->toStartWith('2026-12-01 00:00:00');
});

it('se ejecuta todos los días a las 3 de la mañana de Lima', function () {
    $eventos = array_values(array_filter(
        app(Schedule::class)->events(),
        fn (Event $evento) => str_contains((string) $evento->command, 'api:vaciar-respuestas'),
    ));

    expect($eventos)->toHaveCount(1)
        ->and($eventos[0]->expression)->toBe('0 3 * * *')
        ->and((string) $eventos[0]->timezone)->toBe('America/Lima');
});
