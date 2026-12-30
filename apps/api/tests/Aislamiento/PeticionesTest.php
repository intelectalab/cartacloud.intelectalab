<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

conDosEmpresas();
beforeEach(function () {
    Route::get('prueba/fijar/{id}', function (int $id) {
        Tenancy::fijar($id);

        return array_column(DB::select('select id from local'), 'id');
    });
    Route::get('prueba/fallar/{id}', function (int $id) {
        Tenancy::fijar($id);
        throw new DomainException('falla');
    });
    Route::get('prueba/actual', fn () => ['fijado' => Tenancy::estaFijado(), 'base' => empresaEnLaBase()]);
});

it('una petición no hereda la empresa de la anterior', function () {
    $this->getJson("prueba/fijar/{$this->a->id}")->assertExactJson([$this->a->localId]);

    expect(Tenancy::estaFijado())->toBeFalse()
        ->and(empresaEnLaBase())->toBe('');
    $this->getJson("prueba/fijar/{$this->b->id}")->assertExactJson([$this->b->localId]);
});

it('una petición empieza sin empresa aunque algo la haya dejado fijada', function () {
    Tenancy::fijar($this->a->id);

    $this->getJson('prueba/actual')->assertExactJson(['fijado' => false, 'base' => '']);
});

it('una petición que falla también limpia la empresa', function () {
    $this->getJson("prueba/fallar/{$this->a->id}")->assertServerError();

    expect(Tenancy::estaFijado())->toBeFalse()
        ->and(empresaEnLaBase())->toBe('');
});
