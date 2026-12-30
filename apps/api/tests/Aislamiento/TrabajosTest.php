<?php

use Core\Auth\Tenancy\Tenancy;
use Core\Auth\Tenancy\TenantNoFijado;
use Tests\Aislamiento\Trabajos\TrabajoDePrueba;

conDosEmpresas();
beforeEach(fn () => TrabajoDePrueba::$vistos = []);

it('dos trabajos de empresas distintas no se mezclan', function () {
    TrabajoDePrueba::dispatch()->deTenant($this->a->id);
    TrabajoDePrueba::dispatch()->deTenant($this->b->id);

    expect(TrabajoDePrueba::$vistos)->toBe([
        [$this->a->id, [$this->a->localId]],
        [$this->b->id, [$this->b->localId]],
    ])->and(Tenancy::estaFijado())->toBeFalse();
});

it('un trabajo que falla no deja su empresa fijada', function () {
    expect(fn () => TrabajoDePrueba::dispatch(falla: true)->deTenant($this->a->id))->toThrow(DomainException::class)
        ->and(TrabajoDePrueba::$vistos)->toHaveCount(1)
        ->and(Tenancy::estaFijado())->toBeFalse()
        ->and(empresaEnLaBase())->toBe('');
});

it('un trabajo sin empresa falla con TenantNoFijado aunque haya una fijada', function () {
    Tenancy::fijar($this->a->id);

    expect(fn () => TrabajoDePrueba::dispatch())->toThrow(TenantNoFijado::class)
        ->and(TrabajoDePrueba::$vistos)->toBe([]);
});

it('un trabajo síncrono restablece la empresa de quien lo lanzó', function () {
    Tenancy::fijar($this->a->id);
    TrabajoDePrueba::dispatch()->deTenant($this->b->id);

    expect(TrabajoDePrueba::$vistos)->toHaveCount(1)
        ->and(Tenancy::actual())->toBe($this->a->id)
        ->and(empresaEnLaBase())->toBe((string) $this->a->id);
});
