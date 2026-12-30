<?php

use Core\Auth\Tenancy\Tenancy;
use Core\Auth\Tenancy\TenantNoFijado;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

conDosEmpresas();

it('fija la empresa en el código y en la base', function () {
    Tenancy::fijar($this->a->id);

    expect(Tenancy::actual())->toBe($this->a->id)
        ->and(Tenancy::estaFijado())->toBeTrue()
        ->and(empresaEnLaBase())->toBe((string) $this->a->id);
});

it('olvida la empresa en el código y en la base', function () {
    Tenancy::fijar($this->a->id);
    Tenancy::olvidar();

    expect(Tenancy::estaFijado())->toBeFalse()
        ->and(empresaEnLaBase())->toBe('');
});

it('rechaza un identificador de empresa imposible', function (int $id) {
    expect(fn () => Tenancy::fijar($id))->toThrow(InvalidArgumentException::class)
        ->and(Tenancy::estaFijado())->toBeFalse();
})->with([0, -1]);

it('sin empresa, actual() lanza TenantNoFijado', function () {
    expect(fn () => Tenancy::actual())->toThrow(TenantNoFijado::class);
});

it('sin empresa, una consulta directa devuelve cero filas', function () {
    expect(DB::select('select id from local'))->toBe([]);

    Tenancy::fijar($this->a->id);
    expect(DB::select('select id from local'))->toHaveCount(1);

    Tenancy::olvidar();
    expect(DB::select('select id from local'))->toBe([]);
});

it('ejecutarComo devuelve el resultado y restablece que no había empresa', function () {
    expect(Tenancy::ejecutarComo($this->b->id, fn () => Tenancy::actual()))->toBe($this->b->id)
        ->and(Tenancy::estaFijado())->toBeFalse()
        ->and(empresaEnLaBase())->toBe('');
});

it('ejecutarComo restablece la anterior aunque la acción falle', function () {
    Tenancy::fijar($this->a->id);

    expect(fn () => Tenancy::ejecutarComo($this->b->id, fn () => throw new DomainException('falla')))
        ->toThrow(DomainException::class)
        ->and(Tenancy::actual())->toBe($this->a->id)
        ->and(empresaEnLaBase())->toBe((string) $this->a->id);
});

it('ejecutarComo conserva el error original si la transacción quedó inválida', function () {
    Tenancy::fijar($this->a->id);
    DB::beginTransaction();

    expect(fn () => Tenancy::ejecutarComo($this->b->id, fn () => DB::select('select 1 / 0')))
        ->toThrow(QueryException::class, 'division by zero');

    DB::rollBack();
    expect(Tenancy::actual())->toBe($this->a->id)
        ->and(empresaEnLaBase())->toBe((string) $this->a->id);
});

it('tras cancelar una transacción conserva la empresa del código', function () {
    Tenancy::fijar($this->a->id);
    DB::beginTransaction();
    Tenancy::fijar($this->b->id);
    DB::rollBack();

    expect(Tenancy::actual())->toBe($this->b->id)
        ->and(empresaEnLaBase())->toBe((string) $this->b->id);
});

it('no fija la empresa en la conexión del dueño', function () {
    Tenancy::fijar($this->a->id);

    expect(DB::connection('dueno')->scalar("select current_setting('app.tenant_id', true)"))->toBeIn([null, '']);
});
