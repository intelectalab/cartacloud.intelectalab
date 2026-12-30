<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Contracts\Console\Kernel;
use Tests\Aislamiento\Comandos\ComandoDePrueba;

conDosEmpresas();
beforeEach(function () {
    $this->comando = new ComandoDePrueba;
    app(Kernel::class)->registerCommand($this->comando);
});

it('un comando recorre todas las empresas, una por una', function () {
    $this->artisan('prueba:recorrer')->assertSuccessful()->run();

    expect($this->comando->vistos)->toBe([
        $this->a->id => [$this->a->localId],
        $this->b->id => [$this->b->localId],
    ])->and(Tenancy::estaFijado())->toBeFalse();
});

it('un comando con --tenant trabaja solo con esa', function () {
    $this->artisan('prueba:recorrer', ['--tenant' => (string) $this->b->id])->assertSuccessful()->run();

    expect($this->comando->vistos)->toBe([$this->b->id => [$this->b->localId]]);
});

it('un comando con una empresa inexistente o mal escrita termina con error', function (?string $tenant) {
    $this->artisan('prueba:recorrer', ['--tenant' => $tenant])->assertFailed()->run();

    expect($this->comando->vistos)->toBe([]);
})->with(['999999', '0', '', 'abc', '1 or 1=1', null]);
