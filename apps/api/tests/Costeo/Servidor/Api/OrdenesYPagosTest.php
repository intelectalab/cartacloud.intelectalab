<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Caja\Servidor\TurnoDePrueba;
use Tests\Costeo\Servidor\Api\CostosPorApi as Costos;

conDosEmpresas();

beforeEach(function () {
    $this->surco = Costos::equipo($this->a);
    config(['acceso.horas_de_sesion' => 1_000_000]);
    $this->travelTo('2026-12-30 20:00:00');
    $this->centro = $this->a->localId;
    $this->pollo = Costos::insumo();
    $this->arroz = Costos::insumo(['nombre' => 'Arroz']);
    $this->proveedor = Costos::pedir('POST', 'proveedores', ['razon_social' => 'Avícola San Juan', 'dias_credito' => 15])->json('id');
});

function ordenar(array $cambios = [], string $quien = 'Ana'): TestResponse
{
    return Costos::pedir('POST', 'ordenes-compra', [
        'local_id' => test()->centro, 'proveedor_id' => test()->proveedor, 'entrega_en' => '2027-01-02', 'nota' => 'Temprano',
        'lineas' => [
            ['insumo_id' => test()->pollo, 'cantidad_compra_mil' => 10000, 'precio_unit_cent' => 1850],
            ['insumo_id' => test()->arroz, 'cantidad_compra_mil' => 5000, 'precio_unit_cent' => 400],
        ], ...$cambios,
    ], $quien);
}

function recibir(int $insumo, int $cantidadMil, array $cambios = []): TestResponse
{
    return Costos::pedir('POST', 'recepciones', [
        'local_id' => test()->centro, 'proveedor_id' => test()->proveedor, 'tipo_comprobante' => 'factura', 'doc_proveedor' => 'F001-9',
        'lineas' => [['insumo_id' => $insumo, 'cantidad_compra_mil' => $cantidadMil, 'precio_unit_compra_cent' => 1850, 'igv_unit_compra_cent' => 0]], ...$cambios,
    ]);
}

function cuentaDe(int $recepcion): int
{
    return Costos::pedir('GET', "recepciones/$recepcion")->assertOk()->json('cuenta.id');
}

function turnoAbierto(): TurnoDePrueba
{
    $cajero = Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('usuario')->where('nombre', 'Sara')->value('id'));

    return TurnoDePrueba::abrir(test()->a, $cajero);
}

it('una orden se recibe por partes y sola pasa a recibida', function () {
    $orden = ordenar()->assertCreated()->assertJson(['numero' => 1, 'estado' => 'emitida', 'total_cent' => 20500, 'nota' => 'Temprano', 'pidio' => 'Ana'])->json('id');

    $primera = recibir($this->pollo, 6000, ['orden_compra_id' => $orden])->assertCreated()->json('id');
    Costos::pedir('GET', "ordenes-compra/$orden")->assertJsonPath('estado', 'parcial')
        ->assertJsonPath('lineas.0.recibido_mil', 6000)->assertJsonPath('lineas.0.falta_mil', 4000)->assertJsonPath('recepciones.0.id', $primera);
    Costos::pedir('GET', "recepciones/$primera")->assertJsonPath('orden', ['id' => $orden, 'numero' => 1]);

    recibir($this->pollo, 5000, ['orden_compra_id' => $orden])->assertCreated();
    recibir($this->arroz, 5000, ['orden_compra_id' => $orden])->assertCreated();
    Costos::pedir('GET', "ordenes-compra/$orden")->assertJsonPath('estado', 'recibida')->assertJsonPath('lineas.0.recibido_mil', 11000)->assertJsonPath('lineas.0.falta_mil', 0);

    recibir($this->arroz, 1000, ['orden_compra_id' => $orden])->assertConflict()->assertJsonPath('codigo', 'orden_terminada');
    Costos::pedir('POST', "ordenes-compra/$orden/cancelacion", ['motivo' => 'Ya no'])->assertConflict();
});

it('una orden solo se corrige antes de recibir, y al cancelarla queda el motivo', function () {
    $orden = ordenar()->json('id');
    $cambio = ['proveedor_id' => $this->proveedor, 'lineas' => [['insumo_id' => $this->arroz, 'cantidad_compra_mil' => 1000, 'precio_unit_cent' => 500]]];
    Costos::pedir('PATCH', "ordenes-compra/$orden", $cambio)->assertOk()->assertJsonPath('total_cent', 500)->assertJsonCount(1, 'lineas');
    recibir($this->arroz, 400, ['orden_compra_id' => $orden])->assertCreated();
    Costos::pedir('PATCH', "ordenes-compra/$orden", $cambio)->assertConflict()->assertJsonPath('codigo', 'orden_con_recepciones');
    Costos::pedir('POST', "ordenes-compra/$orden/cancelacion", ['motivo' => ' '])->assertUnprocessable();
    Costos::pedir('POST', "ordenes-compra/$orden/cancelacion", ['motivo' => 'No llegó el resto'])->assertNoContent();

    Costos::pedir('GET', "ordenes-compra/$orden")->assertJson(['estado' => 'cancelada', 'cancelado_motivo' => 'No llegó el resto', 'cancelado_por' => 'Ana']);
    expect(Costos::bitacora('orden_compra.'))->toBe(['orden_compra.emitir', 'orden_compra.editar', 'orden_compra.cancelar']);
});

it('la orden y la compra deben ser del mismo local y proveedor', function () {
    $orden = ordenar()->json('id');
    recibir($this->pollo, 1000, ['orden_compra_id' => $orden, 'proveedor_id' => Costos::proveedor('Otro')])->assertConflict();
    recibir($this->pollo, 1000, ['orden_compra_id' => $orden, 'local_id' => $this->surco])->assertConflict();
    recibir($this->pollo, 1000, ['orden_compra_id' => 999999])->assertNotFound();
});

it('cada local ve sus órdenes y sus cuentas', function () {
    $orden = ordenar()->json('id');
    $cuenta = cuentaDe(recibir($this->pollo, 1000)->json('id'));

    ordenar(quien: 'Nora')->assertForbidden();
    foreach (["ordenes-compra/$orden", "cuentas-por-pagar/$cuenta"] as $ruta) {
        Costos::pedir('GET', $ruta, quien: 'Nora')->assertForbidden();
    }
    foreach (['ordenes-compra', 'cuentas-por-pagar', 'reportes/cuentas-por-pagar', 'cuentas-por-pagar/cajas'] as $ruta) {
        Costos::pedir('GET', $ruta, ['local_id' => $this->centro], 'Nora')->assertForbidden();
        Costos::pedir('GET', $ruta, ['local_id' => $this->surco], 'Nora')->assertOk();
    }
    Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", ['monto_cent' => 100, 'forma' => 'yape'], 'Nora')->assertForbidden();
});

it('cada compra abre una cuenta que vence según el crédito y se paga por partes', function () {
    $cuenta = cuentaDe(recibir($this->pollo, 10000)->json('id'));
    Costos::pedir('GET', "cuentas-por-pagar/$cuenta")->assertJson(['monto_cent' => 18500, 'saldo_cent' => 18500, 'vence_en' => '2027-01-14', 'estado' => 'por_pagar']);

    $pagar = fn (int $monto) => Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", ['monto_cent' => $monto, 'forma' => 'transferencia', 'referencia' => 'Op. 123']);
    $pagar(8500)->assertCreated()->assertJsonPath('saldo_cent', 10000)->assertJsonPath('pagos.0.referencia', 'Op. 123')->assertJsonPath('pagos.0.registrado_por', 'Ana');
    $pagar(10001)->assertUnprocessable()->assertJsonStructure(['campos' => ['monto_cent']]);

    $this->travelTo('2027-01-20 20:00:00');
    Costos::pedir('GET', 'cuentas-por-pagar', ['local_id' => $this->centro, 'estado' => 'vencida'])->assertJsonPath('datos.0.id', $cuenta);
    Costos::pedir('GET', 'reportes/cuentas-por-pagar', ['local_id' => $this->centro])->assertJson([
        'saldo_cent' => 10000, 'vencido_cent' => 10000, 'proveedores' => [['proveedor' => 'Avícola San Juan', 'saldo_cent' => 10000, 'cuentas' => 1]],
    ]);

    $pagar(10000)->assertCreated()->assertJsonPath('estado', 'pagada');
    $pagar(1)->assertConflict()->assertJsonPath('codigo', 'cuenta_pagada');
    Costos::pedir('GET', 'cuentas-por-pagar', ['local_id' => $this->centro, 'estado' => 'por_pagar'])->assertJsonPath('datos', []);
});

it('un pago desde caja sale del turno abierto, y anularlo lo devuelve', function () {
    $turno = turnoAbierto();
    $cuenta = cuentaDe(recibir($this->pollo, 10000)->json('id'));
    Costos::pedir('GET', 'cuentas-por-pagar/cajas', ['local_id' => $this->centro])->assertJsonPath('datos.0.turno_id', $turno->id);

    $pagar = fn (array $datos) => Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", ['monto_cent' => 5000, 'turno_id' => $turno->id, ...$datos]);
    $pagar(['forma' => 'yape'])->assertUnprocessable()->assertJsonStructure(['campos' => ['forma']]);
    $pago = $pagar(['forma' => 'efectivo'])->assertCreated()->assertJsonPath('pagos.0.caja', 'Caja 1')->json('pagos.0.id');
    $movimientos = fn () => Tenancy::ejecutarComo($this->a->id, fn () => DB::table('caja_movimiento')->where('turno_id', $turno->id)->orderBy('ocurrido_en')->orderBy('tipo')->get(['tipo', 'monto_cent', 'causa'])->map(fn ($fila) => (array) $fila)->all());
    expect($movimientos())->toBe([['tipo' => 'egreso', 'monto_cent' => 5000, 'causa' => 'Pago a Avícola San Juan']]);

    Costos::pedir('POST', "pagos-proveedor/$pago/anulacion", ['motivo' => 'Era otro monto'])->assertOk()->assertJsonPath('saldo_cent', 18500)->assertJsonPath('pagos.0.anulado_motivo', 'Era otro monto');
    expect(array_sum(array_map(fn (array $fila) => $fila['tipo'] === 'egreso' ? -$fila['monto_cent'] : $fila['monto_cent'], $movimientos())))->toBe(0);
    Costos::pedir('POST', "pagos-proveedor/$pago/anulacion", ['motivo' => 'Otra vez'])->assertConflict()->assertJsonPath('codigo', 'pago_ya_anulado');
    expect(Costos::bitacora('pago_proveedor.'))->toBe(['pago_proveedor.registrar', 'pago_proveedor.anular']);
});

it('no saca dinero de un turno cerrado ni de otro local', function () {
    $turno = turnoAbierto();
    $cuenta = cuentaDe(recibir($this->pollo, 10000)->json('id'));
    $enSurco = cuentaDe(recibir($this->pollo, 10000, ['local_id' => $this->surco])->json('id'));
    $pago = ['monto_cent' => 5000, 'forma' => 'efectivo', 'turno_id' => $turno->id];
    Costos::pedir('POST', "cuentas-por-pagar/$enSurco/pagos", $pago)->assertUnprocessable();
    $hecho = Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", $pago)->json('pagos.0.id');

    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('turno_caja')->where('id', $turno->id)->update(['estado' => 'cerrado', 'cerrado_en' => '2026-12-31 05:00+00', 'cerrado_por' => $turno->cajeroId, 'esperado_cent' => 15000, 'declarado_cent' => 15000]));
    Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", $pago)->assertConflict()->assertJsonPath('codigo', 'caja_cerrada');
    Costos::pedir('POST', "pagos-proveedor/$hecho/anulacion", ['motivo' => 'x'])->assertConflict()->assertJsonPath('codigo', 'caja_cerrada');
    Costos::pedir('GET', "cuentas-por-pagar/$cuenta")->assertJsonPath('saldo_cent', 13500);
});

it('una compra al contado queda pagada, y si el pago falla no se guarda nada', function () {
    $turno = turnoAbierto();
    $id = recibir($this->pollo, 1000, ['pago' => ['forma' => 'efectivo', 'turno_id' => $turno->id]])->assertCreated()->json('id');
    Costos::pedir('GET', "recepciones/$id")->assertJsonPath('cuenta.saldo_cent', 0);

    recibir($this->pollo, 1000, ['pago' => ['forma' => 'yape', 'turno_id' => $turno->id]])->assertUnprocessable();
    expect(Costos::pedir('GET', 'recepciones', ['local_id' => $this->centro])->json('datos'))->toHaveCount(1);
});

it('quien compra pero no mueve caja no puede pagar desde ella', function () {
    $turno = turnoAbierto();
    $cuenta = cuentaDe(recibir($this->pollo, 10000)->json('id'));
    Tenancy::ejecutarComo($this->a->id, function () {
        $rol = DB::table('rol')->where('nombre', 'Administrador')->value('id');
        DB::table('rol_capacidad')->where('rol_id', $rol)->where('capacidad', 'caja.movimiento')->update(['retirada_en' => now(), 'retirada_motivo' => 'Prueba']);
    });
    $pago = ['monto_cent' => 100, 'forma' => 'efectivo'];

    Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", [...$pago, 'turno_id' => $turno->id])->assertForbidden();
    Costos::pedir('POST', "cuentas-por-pagar/$cuenta/pagos", $pago)->assertCreated();
});
