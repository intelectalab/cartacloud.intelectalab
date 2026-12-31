<?php

use Illuminate\Support\Facades\DB;

function particionesDe(string $tabla): array
{
    return array_column(DB::select('select c.relname as nombre from pg_inherits i join pg_class c on c.oid = i.inhrelid where i.inhparent = ?::regclass order by 1', [$tabla]), 'nombre');
}

it('prepara los próximos meses y repetirlo no cambia nada', function () {
    $this->artisan('base:crear-particiones', ['--meses' => 6])->assertSuccessful();
    foreach (['venta', 'movimiento_inventario', 'auditoria'] as $tabla) {
        $hasta = $tabla.'_'.now('UTC')->startOfMonth()->addMonths(6)->format('Y_m');
        expect(particionesDe($tabla))->toContain($hasta);
    }
    $antes = particionesDe('venta');
    $this->artisan('base:crear-particiones', ['--meses' => 6])->expectsOutput('No hacía falta crear ninguna')->assertSuccessful();
    expect(particionesDe('venta'))->toBe($antes);
});

it('la bitácora de un mes nuevo tampoco se puede cambiar ni vaciar', function () {
    $this->artisan('base:crear-particiones', ['--meses' => 6])->assertSuccessful();
    $nueva = 'auditoria_'.now('UTC')->startOfMonth()->addMonths(6)->format('Y_m');

    expect(DB::connection('pgsql')->scalar("select has_table_privilege('cartacloud_app', '$nueva', 'select')"))->toBeFalse()
        ->and(DB::scalar("select count(*) from pg_trigger where tgrelid = '$nueva'::regclass and not tgisinternal"))->toBeGreaterThan(0);
});

it('pide una cantidad de meses razonable', function (string $meses) {
    $this->artisan('base:crear-particiones', ['--meses' => $meses])->assertFailed();
})->with(['0', '25', 'dos']);
