<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;
use Tests\Costeo\Servidor\Cocina;
use Tests\Reportes\Cuenta;

conDosEmpresas();

const DICIEMBRE = ['--desde' => '2026-12-01', '--hasta' => '2026-12-31'];

beforeEach(function () {
    $this->local = $this->a->localId;
    enLaA(function () {
        $this->brasa = Cocina::plato('Brasa', Cocina::categoria('Fondos'));
        $cuenta = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-11 01:10+00', ['recargo_cent' => 221, 'propina_cent' => 500, 'icbper_cent' => 50, 'envio_cent' => 700]);
        $cuenta->con($this->brasa, 'Brasa', 2, 4000, 420, 700500);
        $cuenta->con($this->brasa, 'Brasa', 1, 0, 0, 700500, ['es_cortesia' => true]);
        $anulada = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00', ['canal' => 'delivery']);
        $anulada->con($this->brasa, 'Brasa', 1, 2000, 210, 700500);
        $anulada->anular('2026-12-12 18:00+00');
    });
});

function enLaA(Closure $accion): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $accion);
}

function resumen(string $tabla): array
{
    return enLaA(fn () => DB::table($tabla)->orderBy('dia_operativo')->orderBy($tabla === 'resumen_venta_dia' ? 'canal' : 'producto_id')->get()
        ->map(fn (object $fila): array => array_diff_key((array) $fila, ['tenant_id' => 0, 'local_id' => 0, 'producto_id' => 0]))->all());
}

it('resume venta y platos con la misma venta neta de los reportes, y repetir no duplica', function () {
    $this->artisan('resumenes:calcular', DICIEMBRE)->assertSuccessful();
    $ventas = resumen('resumen_venta_dia');
    $platos = resumen('resumen_producto_dia');

    expect(array_map(fn (array $fila) => [$fila['dia_operativo'], $fila['canal'], $fila['cuentas'], $fila['venta_neta_cent'], $fila['recargo_cent'], $fila['propina_cent']], $ventas))->toBe([
        ['2026-12-10', 'delivery', 1, 2000, 0, 0],
        ['2026-12-10', 'salon', 1, 4000, 221, 500],
        ['2026-12-12', 'delivery', -1, -2000, 0, 0],
    ])->and(array_map(fn (array $fila) => [$fila['dia_operativo'], $fila['unidades_mil'], $fila['venta_neta_cent'], $fila['cortesia_unidades_mil'], $fila['cortesia_costo_cent']], $platos))->toBe([
        ['2026-12-10', 4000, 6000, 1000, 701],
        ['2026-12-12', -1000, -2000, 0, 0],
    ])->and(array_sum(array_column($ventas, 'venta_neta_cent')))->toBe(enLaA(fn () => VentasDelPeriodo::de(new Periodo(null, '2026-12-01', '2026-12-31'))->total()->ventaNetaCent));

    $this->artisan('resumenes:calcular', DICIEMBRE)->assertSuccessful();
    expect(resumen('resumen_venta_dia'))->toBe($ventas)->and(resumen('resumen_producto_dia'))->toBe($platos);
    $this->artisan('resumenes:comprobar', DICIEMBRE)->assertSuccessful();
});

it('avisa cuando una venta llega tarde y al recalcular vuelve a coincidir', function () {
    $this->artisan('resumenes:calcular', DICIEMBRE)->assertSuccessful();
    enLaA(fn () => Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 21:00+00')->con($this->brasa, 'Brasa', 1, 1000, 105));

    $this->artisan('resumenes:comprobar', DICIEMBRE)->expectsOutputToContain('venta_neta_cent: resumen 4000, ventas 5000')->assertFailed();
    $this->artisan('resumenes:calcular', DICIEMBRE)->assertSuccessful();
    $this->artisan('resumenes:comprobar', DICIEMBRE)->assertSuccessful();
});

it('una fila que ya no tiene ventas queda en cero', function () {
    enLaA(fn () => DB::table('resumen_venta_dia')->insert(['tenant_id' => $this->a->id, 'local_id' => $this->local, 'dia_operativo' => '2026-12-20', 'canal' => 'salon', 'cuentas' => 9, 'venta_neta_cent' => 900, 'costo_cent' => 0, 'recargo_cent' => 0, 'propina_cent' => 0]));
    $this->artisan('resumenes:comprobar', DICIEMBRE)->assertFailed();
    $this->artisan('resumenes:calcular', DICIEMBRE)->assertSuccessful();
    $this->artisan('resumenes:comprobar', DICIEMBRE)->assertSuccessful();
});

it('sin fechas calcula hasta el último día terminado e incluye lo que llegó hace poco', function () {
    $this->travelTo('2027-03-01 20:00:00');
    $this->artisan('resumenes:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();

    expect(array_unique(array_column(resumen('resumen_venta_dia'), 'dia_operativo')))->toContain('2026-12-10');
    $this->artisan('resumenes:calcular', ['--desde' => 'ayer'])->assertFailed();
});
