<?php

use Tests\Costeo\Servidor\Api\CostosPorApi as Costos;

conDosEmpresas();

beforeEach(function () {
    $this->surco = Costos::equipo($this->a);
});

it('crea, edita, archiva y reactiva un insumo, y lo anota', function () {
    $lacteos = collect(Costos::pedir('GET', 'alergenos')->assertOk()->json('datos'))->firstWhere('codigo', 'lacteos')['id'];
    $id = Costos::pedir('POST', 'insumos', [...Costos::POLLO, 'stock_minimo_mil' => 2000000, 'alergeno_ids' => [$lacteos]])
        ->assertCreated()->assertJson(['nombre' => 'Pollo', 'activo' => true, 'alergeno_ids' => [$lacteos], 'unidad_en_uso' => false])
        ->assertJsonMissingPath('tenant_id')->json('id');
    Costos::pedir('PATCH', "insumos/$id", ['nombre' => 'Pollo entero'])->assertOk()
        ->assertJson(['nombre' => 'Pollo entero', 'stock_minimo_mil' => 2000000, 'alergeno_ids' => [$lacteos]]);
    Costos::pedir('PATCH', "insumos/$id", ['alergeno_ids' => []])->assertOk()->assertJson(['alergeno_ids' => []]);
    Costos::pedir('POST', "insumos/$id/baja", [])->assertUnprocessable();
    Costos::pedir('POST', "insumos/$id/baja", ['motivo' => 'Ya no se usa'])->assertNoContent();
    Costos::pedir('GET', "insumos/$id")->assertJsonPath('activo', false);
    Costos::pedir('POST', "insumos/$id/alta")->assertNoContent();

    expect(Costos::pedir('GET', "insumos/$id")->json('activo'))->toBeTrue()
        ->and(Costos::bitacora('insumo.'))->toBe(['insumo.crear', 'insumo.editar', 'insumo.editar', 'insumo.archivar', 'insumo.reactivar']);
});

it('busca insumos y filtra los activos y las preparaciones', function () {
    $pollo = Costos::insumo();
    $aderezo = Costos::insumo(['nombre' => 'Aderezo', 'es_preparacion' => true]);
    Costos::pedir('POST', "insumos/$pollo/baja", ['motivo' => 'x'])->assertNoContent();

    expect(array_column(Costos::pedir('GET', 'insumos')->json('datos'), 'id'))->toBe([$aderezo, $pollo])
        ->and(array_column(Costos::pedir('GET', 'insumos', ['q' => 'poll'])->json('datos'), 'id'))->toBe([$pollo])
        ->and(array_column(Costos::pedir('GET', 'insumos', ['activo' => 'true'])->json('datos'), 'id'))->toBe([$aderezo])
        ->and(array_column(Costos::pedir('GET', 'insumos', ['es_preparacion' => 'false'])->json('datos'), 'id'))->toBe([$pollo]);
});

it('no cambia la unidad de un insumo con movimientos', function () {
    $id = Costos::insumo();
    Costos::comprar($this->a->localId, $id, 1200)->assertCreated();

    Costos::pedir('PATCH', "insumos/$id", ['factor_conversion' => 500])->assertConflict()->assertJsonPath('codigo', 'unidad_en_uso');
    Costos::pedir('GET', "insumos/$id")->assertJsonPath('unidad_en_uso', true);
});

it('quien trabaja en un local ve los insumos y no los cambia', function () {
    $id = Costos::insumo();

    Costos::pedir('GET', 'insumos', quien: 'Sara')->assertOk()->assertJsonCount(1, 'datos');
    Costos::pedir('GET', "insumos/$id", quien: 'Coco')->assertOk();
    Costos::pedir('GET', 'insumos', quien: 'Memo')->assertForbidden();
    Costos::pedir('POST', 'insumos', Costos::POLLO, 'Nora')->assertForbidden();
    Costos::pedir('PATCH', "insumos/$id", ['nombre' => 'x'], 'Sara')->assertForbidden();
    Costos::pedir('POST', "insumos/$id/baja", ['motivo' => 'x'], 'Sara')->assertForbidden();
});

it('rechaza datos incompletos', function (array $cambios, string $campo) {
    Costos::pedir('POST', 'insumos', [...Costos::POLLO, ...$cambios])->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
})->with([
    'sin nombre' => [['nombre' => ''], 'nombre'],
    'factor cero' => [['factor_conversion' => 0], 'factor_conversion'],
    'modo desconocido' => [['modo_descarga' => 'otra'], 'modo_descarga'],
    'mínimo con decimales' => [['stock_minimo_mil' => 1.5], 'stock_minimo_mil'],
]);

it('rechaza un alérgeno que no existe', function () {
    Costos::pedir('POST', 'insumos', [...Costos::POLLO, 'alergeno_ids' => [999999]])->assertUnprocessable()->assertJsonPath('codigo', 'relacion_invalida');
});

it('administra proveedores y lo anota', function () {
    $id = Costos::pedir('POST', 'proveedores', ['razon_social' => 'Avícola', 'ruc' => '20123456789', 'dias_credito' => 7])
        ->assertCreated()->assertJson(['razon_social' => 'Avícola', 'ruc' => '20123456789', 'dias_credito' => 7, 'activo' => true])->json('id');
    Costos::pedir('PATCH', "proveedores/$id", ['contacto' => 'Rosa'])->assertOk()->assertJson(['contacto' => 'Rosa', 'dias_credito' => 7]);
    Costos::pedir('POST', 'proveedores', ['razon_social' => 'Otra', 'ruc' => '20123456789'])->assertConflict()->assertJsonPath('codigo', 'ya_existe');
    Costos::pedir('POST', 'proveedores', ['razon_social' => 'Otra', 'ruc' => '123'])->assertUnprocessable()->assertJsonStructure(['campos' => ['ruc']]);
    Costos::pedir('POST', "proveedores/$id/baja", ['motivo' => 'Cerró'])->assertNoContent();
    Costos::pedir('POST', "proveedores/$id/alta")->assertNoContent();

    expect(array_column(Costos::pedir('GET', 'proveedores', ['q' => '2012'])->json('datos'), 'id'))->toBe([$id])
        ->and(Costos::bitacora('proveedor.'))->toBe(['proveedor.crear', 'proveedor.editar', 'proveedor.archivar', 'proveedor.reactivar']);
});

it('los proveedores los ve quien compra y los cambia quien compra en toda la empresa', function () {
    $id = Costos::proveedor();

    Costos::pedir('GET', 'proveedores', quien: 'Nora')->assertOk()->assertJsonCount(1, 'datos');
    Costos::pedir('GET', 'proveedores', quien: 'Sara')->assertForbidden();
    Costos::pedir('POST', 'proveedores', ['razon_social' => 'x'], 'Nora')->assertForbidden();
    Costos::pedir('PATCH', "proveedores/$id", ['razon_social' => 'x'], 'Nora')->assertForbidden();
});
