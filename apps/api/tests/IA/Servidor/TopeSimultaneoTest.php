<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Symfony\Component\Process\Process;
use Tests\IA\Servidor\Ia;

conDosEmpresas();

function limpiarIa(): void
{
    DB::connection('dueno')->transaction(function ($dueno) {
        $dueno->select("select set_config('app.tenant_id', ?, true)", [(string) test()->a->id]);
        $dueno->table('ia_inferencia')->delete();
        $dueno->table('ia_consumo_mes')->delete();
        $dueno->table('nucleo.ia_clave')->delete();
        $dueno->table('nucleo.ia_tope_plan')->where('tope_mc', test()->tope)->delete();
    });
}

beforeEach(function () {
    Tenancy::fijar($this->a->id);
    Ia::guardarClave();
    Ia::falsa()->falla(MotivoDeFallo::Tiempo);
    Ia::preguntar('Hola', 1000);
    $this->maximo = Ia::consumo();
    $this->salirDeLaTransaccionDePrueba();
    $this->tope = $this->maximo * 3 + 1;
    Tenancy::fijar($this->a->id);
    Ia::guardarClave();
    Ia::tope($this->tope);
});

afterEach(fn () => limpiarIa());

it('seis llamadas a la vez no pasan un tope que alcanza para tres', function () {
    $procesos = array_map(function () {
        $proceso = new Process([PHP_BINARY, __DIR__.'/preguntar-a-la-vez.php', (string) test()->a->id, '3'], timeout: 40);
        $proceso->start();

        return $proceso;
    }, range(1, 6));
    $estados = array_map(function (Process $proceso) {
        $proceso->wait();

        return $proceso->getOutput().$proceso->getErrorOutput();
    }, $procesos);
    sort($estados);

    $costos = array_column(Ia::registros(), 'costo_mc');
    expect($estados)->toBe(['Respondida', 'Respondida', 'Respondida', 'TopeAlcanzado', 'TopeAlcanzado', 'TopeAlcanzado'])
        ->and(Ia::consumo())->toBe(array_sum($costos))
        ->and(Ia::consumo())->toBeGreaterThan(0)->toBeLessThan($this->tope);
});
