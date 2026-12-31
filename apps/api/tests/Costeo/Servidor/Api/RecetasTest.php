<?php

use Tests\Carta\CartaDePrueba;
use Tests\Costeo\Servidor\Api\CostosPorApi as Costos;

conDosEmpresas();

beforeEach(function () {
    $this->surco = Costos::equipo($this->a);
    $this->plato = CartaDePrueba::crear($this->a)['productoId'];
    $this->ajeno = CartaDePrueba::crear($this->b)['productoId'];
    $this->pollo = Costos::insumo();
    $this->receta = ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 200000, 'rendimiento_bp' => 7700]], 'procedimiento' => 'Marinar y hornear.'];
});

it('un plato sin receta responde vacío', function () {
    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->a->localId])->assertOk()->assertJson(['version' => null]);
    expect(Costos::bitacora('receta.'))->toBe([]);
});

it('guarda versiones, muestra la vigente y conserva las anteriores', function () {
    Costos::comprar($this->a->localId, $this->pollo, 1200)->assertCreated();
    Costos::pedir('POST', "productos/$this->plato/receta", $this->receta)->assertCreated()->assertJsonPath('version.numero', 1);
    Costos::pedir('POST', "productos/$this->plato/receta", ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 100000]]])
        ->assertCreated()->assertJsonPath('version.numero', 2);

    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->a->localId])->assertOk()
        ->assertJsonPath('version.numero', 2)->assertJsonPath('version.vigente', true)->assertJsonPath('version.ingredientes.0.rendimiento_bp', 10000)
        ->assertJsonPath('costo.costo_mc', 120000)->assertJsonPath('costo.sin_costo', []);
    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->a->localId, 'numero' => 1])->assertOk()
        ->assertJsonPath('version.vigente', false)->assertJsonPath('version.procedimiento', 'Marinar y hornear.')
        ->assertJsonPath('version.ingredientes.0.nombre', 'Pollo')->assertJsonPath('version.ingredientes.0.unidad_consumo', 'g')
        ->assertJsonPath('version.ingredientes.0.cantidad_bruta_mil', 259740)->assertJsonPath('costo.costo_mc', 311688);
    Costos::pedir('GET', "productos/$this->plato/receta", ['numero' => 9])->assertNotFound();

    $versiones = Costos::pedir('GET', "productos/$this->plato/receta/versiones")->assertOk()->json('datos');
    expect(array_column($versiones, 'numero'))->toBe([2, 1])->and($versiones[0]['creado_por'])->toBe('Ana')
        ->and(Costos::bitacora('receta.'))->toBe(['receta.guardar_version', 'receta.guardar_version', 'receta.ver', 'receta.ver']);
});

it('la cocina ve los gramajes y no los costos', function () {
    Costos::comprar($this->a->localId, $this->pollo, 1200)->assertCreated();
    Costos::pedir('POST', "productos/$this->plato/receta", $this->receta)->assertCreated();

    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->a->localId], 'Coco')->assertOk()
        ->assertJsonPath('version.ingredientes.0.cantidad_neta_mil', 200000)->assertJsonPath('version.ingredientes.0.costo_mc', null)->assertJsonPath('costo', null);
    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->surco], 'Coco')->assertForbidden();
    Costos::pedir('GET', "productos/$this->plato/receta", quien: 'Coco')->assertForbidden();
    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->a->localId], 'Memo')->assertForbidden();
    Costos::pedir('POST', "productos/$this->plato/receta", $this->receta, 'Nora')->assertForbidden();
    Costos::pedir('GET', "productos/$this->plato/receta", ['local_id' => $this->surco], 'Nora')->assertOk()
        ->assertJsonPath('costo.sin_costo.0.nombre', 'Pollo');
});

it('la receta de un plato ajeno no existe', function () {
    Costos::pedir('GET', "productos/$this->ajeno/receta")->assertNotFound();
    Costos::pedir('GET', "productos/$this->ajeno/receta/versiones")->assertNotFound();
    Costos::pedir('POST', "productos/$this->ajeno/receta", $this->receta)->assertNotFound();
});

it('una preparación lleva receta y rendimiento, y sus alérgenos llegan al plato', function () {
    $gluten = collect(Costos::pedir('GET', 'alergenos')->json('datos'))->firstWhere('codigo', 'gluten')['id'];
    $harina = Costos::insumo(['nombre' => 'Harina', 'alergeno_ids' => [$gluten]]);
    $masa = Costos::insumo(['nombre' => 'Masa', 'es_preparacion' => true]);
    $receta = ['ingredientes' => [['insumo_id' => $harina, 'cantidad_neta_mil' => 1000000]], 'rendimiento_mil' => 1500000];

    Costos::pedir('POST', "insumos/$this->pollo/receta", $receta)->assertConflict()->assertJsonPath('codigo', 'no_es_preparacion');
    Costos::pedir('POST', "insumos/$masa/receta", ['ingredientes' => $receta['ingredientes']])->assertUnprocessable()->assertJsonStructure(['campos' => ['rendimiento_mil']]);
    Costos::pedir('POST', "insumos/$masa/receta", $receta)->assertCreated();
    Costos::pedir('GET', "insumos/$masa/receta")->assertOk()->assertJsonPath('version.rendimiento_mil', 1500000);
    Costos::pedir('GET', "insumos/$masa/receta/versiones")->assertOk()->assertJsonCount(1, 'datos');
    Costos::pedir('POST', "productos/$this->plato/receta", ['ingredientes' => [['insumo_id' => $masa, 'cantidad_neta_mil' => 100000]]])->assertCreated();

    Costos::pedir('GET', "productos/$this->plato/receta")->assertJsonPath('alergenos', ['Gluten'])->assertJsonPath('version.ingredientes.0.es_preparacion', true);
});

it('rechaza una receta sin ingredientes, repetida o que se usa a sí misma', function () {
    $masa = Costos::insumo(['nombre' => 'Masa', 'es_preparacion' => true]);
    $de = fn (int ...$ids): array => array_map(fn (int $id): array => ['insumo_id' => $id, 'cantidad_neta_mil' => 1000], $ids);

    Costos::pedir('POST', "productos/$this->plato/receta", ['ingredientes' => []])->assertUnprocessable();
    Costos::pedir('POST', "productos/$this->plato/receta", ['ingredientes' => $de($this->pollo, $this->pollo)])->assertUnprocessable();
    Costos::pedir('POST', "insumos/$masa/receta", ['ingredientes' => $de($masa), 'rendimiento_mil' => 1000])->assertUnprocessable()->assertJsonPath('motivo', 'preparacion_dentro_de_preparacion');
});
