<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Permisos\Local;
use Tests\Costeo\Servidor\Api\CostosPorApi;

conDosEmpresas();

beforeEach(function () {
    $this->surco = CostosPorApi::equipo($this->a);
    $this->central = Tenancy::ejecutarComo($this->a->id, fn () => Local::query()->create(['nombre' => 'Central', 'direccion' => 'x', 'tipo' => 'cocina_central'])->id);
    $this->pollo = CostosPorApi::insumo();
    $this->salsa = CostosPorApi::insumo(['nombre' => 'Salsa', 'es_preparacion' => true]);
    CostosPorApi::comprar($this->central, $this->pollo, 1000)->assertCreated();
    CostosPorApi::pedir('POST', "insumos/$this->salsa/receta", ['rendimiento_mil' => 1000000, 'ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 1000000, 'rendimiento_bp' => 10000]]])->assertSuccessful();
});

function producir(int $tandas, int $producido): array
{
    return CostosPorApi::pedir('POST', 'lotes', ['central_id' => test()->central, 'insumo_id' => test()->salsa, 'tandas_mil' => $tandas, 'producido_mil' => $producido])->assertCreated()->json();
}

function pedirSalsa(int $cantidad, string $quien = 'Sara'): array
{
    $id = CostosPorApi::pedir('POST', 'pedidos-central', [
        'local_origen_id' => test()->a->localId, 'central_id' => test()->central, 'lineas' => [['insumo_id' => test()->salsa, 'pedido_mil' => $cantidad]],
    ], $quien)->assertCreated()->json('id');

    return [$id, CostosPorApi::pedir('GET', "pedidos-central/$id")->json('lineas.0.id')];
}

function stock(int $localId, int $insumoId): array
{
    return Tenancy::ejecutarComo(test()->a->id, function () use ($localId, $insumoId): array {
        $fila = DB::table('insumo_stock')->where('insumo_id', $insumoId)->whereIn('almacen_id', DB::table('almacen')->where('local_id', $localId)->select('id'))->first();

        return [$fila->cantidad_mil ?? 0, $fila->costo_promedio_mc ?? 0];
    });
}

it('el costo del lote se reparte sobre lo realmente producido', function () {
    $lote = producir(2000, 1600000);

    expect($lote['codigo'])->toMatch('/^L\d{6}-01$/');
    $visto = CostosPorApi::pedir('GET', "lotes/{$lote['id']}")->assertOk()->json();
    expect([$visto['teorico_mil'], $visto['merma_mil'], $visto['merma_bp'], $visto['queda_mil'], $visto['costo_total_cent']])->toBe([2000000, 400000, 2000, 1600000, 2000]);
    expect($visto['costo_unit_mc'])->toBe(intdiv(2000 * 1000 * 1000, 1600000));
    expect(stock($this->central, $this->salsa)[0])->toBe(1600000)->and(stock($this->central, $this->pollo)[0])->toBe(8000000);
    expect(producir(1000, 1000000)['codigo'])->toEndWith('-02');
});

it('solo una cocina central registra lotes', function () {
    CostosPorApi::pedir('POST', 'lotes', ['central_id' => $this->surco, 'insumo_id' => $this->salsa, 'tandas_mil' => 1000, 'producido_mil' => 1000])
        ->assertStatus(409)->assertJsonPath('codigo', 'no_es_cocina_central');
    CostosPorApi::pedir('GET', 'lotes', quien: 'Sara')->assertForbidden();
});

it('despacha con lote, recibe conforme y deja el rastro', function () {
    $lote = producir(1000, 1000000);
    [$id, $linea] = pedirSalsa(300000);
    $despachar = fn (array $datos) => CostosPorApi::pedir('POST', "pedidos-central/$id/despacho", ['lineas' => [['linea_id' => $linea, ...$datos]]]);

    $despachar(['despachado_mil' => 300000])->assertStatus(422);
    $despachar(['despachado_mil' => 1000001, 'lote_id' => $lote['id']])->assertStatus(422);
    $despachar(['despachado_mil' => 0])->assertStatus(422);
    $despachar(['despachado_mil' => 300000, 'lote_id' => $lote['id']])->assertNoContent();
    expect(stock($this->central, $this->salsa)[0])->toBe(700000)->and(stock($this->a->localId, $this->salsa)[0])->toBe(0);
    $despachar(['despachado_mil' => 1, 'lote_id' => $lote['id']])->assertStatus(409)->assertJsonPath('codigo', 'pedido_avanzado');

    CostosPorApi::pedir('POST', "pedidos-central/$id/recepcion", ['lineas' => [['linea_id' => $linea, 'recibido_mil' => 300000]]], 'Sara')->assertNoContent();
    expect(stock($this->a->localId, $this->salsa))->toBe([300000, stock($this->central, $this->salsa)[1]]);
    CostosPorApi::pedir('GET', "pedidos-central/$id", quien: 'Sara')->assertJson(['estado' => 'recibido', 'lineas' => [['lote' => $lote['codigo'], 'costo_unit_mc' => null]]]);
    CostosPorApi::pedir('GET', "lotes/{$lote['id']}")->assertJson(['queda_mil' => 700000, 'destinos' => [['pedido_id' => $id, 'local' => 'Centro', 'recibido_mil' => 300000, 'estado' => 'recibido']]]);
    expect(CostosPorApi::bitacora('pedido_central.'))->toBe(['pedido_central.crear', 'pedido_central.despachar', 'pedido_central.recibir']);
});

it('un producto puede salir de varios lotes', function () {
    [$uno, $dos] = [producir(1000, 200000)['id'], producir(1000, 200000)['id']];
    [$id, $linea] = pedirSalsa(300000);
    CostosPorApi::pedir('POST', "pedidos-central/$id/despacho", ['lineas' => [
        ['linea_id' => $linea, 'despachado_mil' => 200000, 'lote_id' => $uno], ['linea_id' => $linea, 'despachado_mil' => 100000, 'lote_id' => $dos],
    ]])->assertNoContent();
    $lineas = CostosPorApi::pedir('GET', "pedidos-central/$id")->assertJsonCount(2, 'lineas')->assertJsonPath('productos', 1)->json('lineas');

    CostosPorApi::pedir('POST', "pedidos-central/$id/recepcion", ['lineas' => [['linea_id' => $linea, 'recibido_mil' => 200000]]], 'Sara')->assertStatus(422);
    $recibidas = array_map(fn (array $una): array => ['linea_id' => $una['id'], 'recibido_mil' => $una['despachado_mil']], $lineas);
    CostosPorApi::pedir('POST', "pedidos-central/$id/recepcion", ['lineas' => $recibidas], 'Sara')->assertNoContent();
    expect(stock($this->a->localId, $this->salsa)[0])->toBe(300000);
    CostosPorApi::pedir('GET', 'lotes', ['con_saldo' => 'true'])->assertJsonCount(1, 'datos');
});

it('la diferencia exige explicación y solo entra lo recibido', function () {
    $lote = producir(1000, 1000000)['id'];
    [$id, $linea] = pedirSalsa(300000);
    CostosPorApi::pedir('POST', "pedidos-central/$id/despacho", ['lineas' => [['linea_id' => $linea, 'despachado_mil' => 300000, 'lote_id' => $lote]]])->assertNoContent();
    $recibir = fn (array $mas = []) => CostosPorApi::pedir('POST', "pedidos-central/$id/recepcion", ['lineas' => [['linea_id' => $linea, 'recibido_mil' => 250000]], ...$mas], 'Sara');

    $recibir()->assertStatus(422);
    $recibir(['nota' => 'Se derramó una bolsa'])->assertNoContent();
    expect(stock($this->a->localId, $this->salsa)[0])->toBe(250000);
    CostosPorApi::pedir('GET', "pedidos-central/$id")->assertJson(['estado' => 'con_diferencia', 'diferencia_nota' => 'Se derramó una bolsa']);
    CostosPorApi::pedir('GET', 'reportes/cocina-central')->assertOk()->assertJson(['lotes' => 1, 'pedidos' => 1, 'pedidos_con_diferencia' => 1, 'por_atender' => 0, 'productos' => [['insumo' => 'Salsa', 'producido_mil' => 1000000]]]);
});

it('cada local maneja solo sus pedidos', function () {
    [$id] = pedirSalsa(1000);
    CostosPorApi::pedir('GET', "pedidos-central/$id", quien: 'Nora')->assertForbidden();
    CostosPorApi::pedir('GET', 'pedidos-central', quien: 'Nora')->assertJsonPath('datos', []);
    CostosPorApi::pedir('POST', "pedidos-central/$id/anulacion", ['motivo' => 'x'], 'Nora')->assertForbidden();
    CostosPorApi::pedir('POST', "pedidos-central/$id/despacho", ['lineas' => []], 'Sara')->assertForbidden();
    CostosPorApi::pedir('GET', 'pedidos-central/centrales', quien: 'Sara')->assertExactJson(['datos' => [['id' => $this->central, 'nombre' => 'Central']]]);
    CostosPorApi::pedir('POST', "pedidos-central/$id/anulacion", ['motivo' => 'Ya no hace falta'], 'Sara')->assertNoContent();
    CostosPorApi::pedir('GET', 'pedidos-central', ['estado' => 'anulado'], 'Sara')->assertJsonCount(1, 'datos');
    CostosPorApi::pedir('POST', 'pedidos-central', ['local_origen_id' => $this->a->localId, 'central_id' => $this->surco, 'lineas' => [['insumo_id' => $this->salsa, 'pedido_mil' => 1]]], 'Sara')->assertStatus(409);
});
