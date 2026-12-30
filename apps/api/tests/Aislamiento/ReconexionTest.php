<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

conDosEmpresas();
beforeEach(fn () => DB::rollBack());

it('tras reconectar vuelve a fijar la empresa', function () {
    Tenancy::fijar($this->a->id);
    DB::reconnect();

    expect(empresaEnLaBase())->toBe((string) $this->a->id);
});

it('si el servidor corta la conexión, la siguiente consulta conserva la empresa', function () {
    Tenancy::fijar($this->a->id);
    $proceso = DB::scalar('select pg_backend_pid()');
    try {
        DB::select('select pg_terminate_backend(pg_backend_pid())');
    } catch (Throwable) {
    }

    expect(DB::scalar('select pg_backend_pid()'))->not->toBe($proceso)
        ->and(empresaEnLaBase())->toBe((string) $this->a->id);
});

it('fija la empresa aunque la conexión se abra después', function () {
    DB::purge();
    Tenancy::fijar($this->b->id);

    expect(DB::getConnections())->not->toHaveKey('pgsql')
        ->and(empresaEnLaBase())->toBe((string) $this->b->id);
});

it('fuera de una transacción, cancelar otra anterior no cambia la empresa', function () {
    Tenancy::fijar($this->a->id);
    DB::beginTransaction();
    Tenancy::fijar($this->b->id);
    DB::rollBack();

    expect(empresaEnLaBase())->toBe((string) $this->b->id);
});
