<?php

use Core\Auth\Tenancy\CacheDeTenant;
use Core\Auth\Tenancy\Tenancy;
use Core\Auth\Tenancy\TenantAjeno;
use Core\Auth\Tenancy\TenantNoFijado;
use Illuminate\Support\Facades\DB;
use Tests\Aislamiento\Modelos\LocalDePrueba;

conDosEmpresas();

const DATOS_DE_LOCAL = ['nombre' => 'Nuevo', 'direccion' => 'Jr. Nuevo 456'];

it('solo ve lo suyo', function () {
    Tenancy::fijar($this->a->id);

    expect(LocalDePrueba::pluck('id')->all())->toBe([$this->a->localId])
        ->and(LocalDePrueba::find($this->a->localId))->not->toBeNull()
        ->and(LocalDePrueba::find($this->b->localId))->toBeNull();
});

it('filtra por sí solo, aunque la base no proteja la tabla', function () {
    $dueno = DB::connection('dueno');
    $dueno->beginTransaction();
    try {
        $dueno->unprepared('alter table local no force row level security');
        Tenancy::fijar($this->a->id);
        $locales = [$this->a->localId, $this->b->localId];

        expect($dueno->table('local')->whereIn('id', $locales)->count())->toBe(2)
            ->and(LocalDePrueba::on('dueno')->pluck('id')->all())->toBe([$this->a->localId])
            ->and(LocalDePrueba::on('dueno')->find($this->b->localId))->toBeNull()
            ->and(LocalDePrueba::on('dueno')->whereKey($locales)->update(['nombre' => 'Cambiado']))->toBe(1);
    } finally {
        $dueno->rollBack();
    }
});

it('asigna la empresa al crear', function () {
    Tenancy::fijar($this->a->id);

    expect(LocalDePrueba::create(DATOS_DE_LOCAL)->tenant_id)->toBe($this->a->id)
        ->and(LocalDePrueba::create([...DATOS_DE_LOCAL, 'tenant_id' => (string) $this->a->id])->exists)->toBeTrue()
        ->and(LocalDePrueba::count())->toBe(3);
});

it('rechaza crear para otra empresa', function () {
    Tenancy::fijar($this->a->id);

    expect(fn () => LocalDePrueba::create([...DATOS_DE_LOCAL, 'tenant_id' => $this->b->id]))->toThrow(TenantAjeno::class);
});

it('rechaza cambiar la empresa de un registro', function () {
    Tenancy::fijar($this->a->id);

    expect(fn () => LocalDePrueba::first()->update(['tenant_id' => $this->b->id]))->toThrow(TenantAjeno::class);
});

it('rechaza guardar un registro leído con otra empresa', function () {
    Tenancy::fijar($this->a->id);
    $local = LocalDePrueba::first();
    Tenancy::fijar($this->b->id);

    expect(fn () => $local->update(['nombre' => 'Cambiado']))->toThrow(TenantAjeno::class);
});

it('sin empresa lanza TenantNoFijado', function (Closure $accion) {
    expect($accion)->toThrow(TenantNoFijado::class);
})->with([
    'al consultar' => [fn () => LocalDePrueba::count()],
    'al crear' => [fn () => LocalDePrueba::create(DATOS_DE_LOCAL)],
    'al pedir una clave de caché' => [fn () => CacheDeTenant::clave('carta')],
]);

it('dos empresas obtienen claves de caché distintas', function () {
    $clave = fn () => CacheDeTenant::clave('carta');

    expect(Tenancy::ejecutarComo($this->a->id, $clave))->toBe("t{$this->a->id}:carta")
        ->and(Tenancy::ejecutarComo($this->b->id, $clave))->toBe("t{$this->b->id}:carta");
});
