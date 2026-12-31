<?php

use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Pos\Infrastructure\IA\TopeDePlan;
use Tests\IA\Servidor\Ia;

const MODELO_NUEVO = [
    'modelo' => 'gpt-6.1-terra', '--entrada' => '1.00', '--salida' => '5', '--soles-por-dolar' => '3.55',
    '--razonamiento' => 'low', '--fuente' => 'https://developers.openai.com/api/docs/pricing',
];

it('cambia el modelo y sus precios, y conserva el anterior en el historial', function () {
    Ia::guardarClave();
    $falsa = Ia::falsa()->contesta('{"listo":true}');

    $this->artisan('ia:cambiar-modelo', MODELO_NUEVO)->assertSuccessful();

    $vigente = ModeloDeIa::vigente('openai');
    expect($vigente->only(['modelo', 'razonamiento', 'precio_entrada', 'precio_salida', 'soles_por_dolar']))
        ->toBe(['modelo' => 'gpt-6.1-terra', 'razonamiento' => 'low', 'precio_entrada' => 1_000_000, 'precio_salida' => 5_000_000, 'soles_por_dolar' => 35_500])
        ->and($falsa->recibidas)->toHaveCount(1)
        ->and(DB::table('nucleo.ia_modelo')->count())->toBe(2);
});

it('no cambia a un modelo que la clave no puede usar', function () {
    Ia::guardarClave();
    Ia::falsa()->falla(MotivoDeFallo::ModeloNoDisponible);

    $this->artisan('ia:cambiar-modelo', MODELO_NUEVO)->assertFailed();
    expect(ModeloDeIa::vigente('openai')->modelo)->toBe('gpt-6-luna');
});

it('rechaza precios mal escritos', function (string $campo, string $valor) {
    $this->artisan('ia:cambiar-modelo', [...MODELO_NUEVO, $campo => $valor])->expectsOutputToContain('Revisa los datos')->assertFailed();
    expect(DB::table('nucleo.ia_modelo')->count())->toBe(1);
})->with([['--entrada', '1,00'], ['--entrada', '0'], ['--salida', '-1'], ['--salida', '1.1234567'], ['--soles-por-dolar', '0.5'], ['--fuente', 'internet']]);

it('cambia el tope de un plan', function () {
    $this->artisan('ia:cambiar-tope', ['plan' => 'local', 'soles' => '4.50'])->assertSuccessful();

    expect(TopeDePlan::vigente('local'))->toBe(450_000)->and(TopeDePlan::vigente('cadena'))->toBe(1_000_000);
});

it('rechaza un plan o un monto que no existe', function (string $plan, string $soles) {
    $this->artisan('ia:cambiar-tope', ['plan' => $plan, 'soles' => $soles])->assertFailed();
})->with([['gratis', '4'], ['local', '-4'], ['local', 'cuatro'], ['local', '4.555']]);
