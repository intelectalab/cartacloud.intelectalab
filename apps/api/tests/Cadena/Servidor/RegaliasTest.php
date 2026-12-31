<?php

use Pos\Infrastructure\Costeo\Calendario;
use Tests\Cadena\Servidor\Marca;

conDosEmpresas();

beforeEach(function () {
    Marca::duenos($this->a, $this->b);
    Marca::vender($this->b, Marca::mesPasado('-10'), 100000, 10500);
    $this->franquicia = Marca::unir();
});

it('prepara la regalía de un mes cerrado sin emitirla', function () {
    $ruta = "franquicias/$this->franquicia/regalias";
    $id = Marca::pedir('POST', $ruta, ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 100000])->assertCreated()->json('id');

    Marca::pedir('GET', "regalias/$id")->assertOk()->assertJson([
        'franquicia' => 'Franquicia Norte', 'desde' => Marca::mesPasado('-01'), 'hasta' => Marca::finDelMesPasado(), 'total_cent' => 8000, 'facturada' => false,
        'factura' => ['ruc' => '20222222222', 'razon_social' => 'Pollería', 'emitida' => false, 'conceptos' => [['valor_cent' => 6000], ['valor_cent' => 2000]]],
    ]);
    Marca::pedir('POST', $ruta, ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 100000])->assertStatus(409)->assertJsonPath('codigo', 'regalia_preparada');
    Marca::pedir('POST', "regalias/$id/anulacion", ['motivo' => 'Recalcular'])->assertNoContent();
    Marca::pedir('POST', $ruta, ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 100000])->assertCreated();
    Marca::pedir('GET', 'regalias')->assertJsonCount(2, 'datos');
});

it('no prepara meses abiertos, anteriores al contrato ni con ventas que cambiaron', function () {
    $ruta = "franquicias/$this->franquicia/regalias";
    Marca::pedir('POST', $ruta, ['mes' => substr(Calendario::hoy(), 0, 7), 'venta_neta_cent' => 0])->assertStatus(409)->assertJsonPath('codigo', 'mes_sin_terminar');
    Marca::pedir('POST', $ruta, ['mes' => '2025-12', 'venta_neta_cent' => 0])->assertStatus(422);
    Marca::pedir('POST', $ruta, ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 90000])->assertStatus(409)->assertJson(['codigo' => 'ventas_cambiaron', 'venta_neta_cent' => 100000]);
});

it('avisa del mes terminado que falta preparar', function () {
    $pendiente = fn () => Marca::pedir('GET', 'reportes/franquicias')->assertOk()->json('datos.0.mes_por_preparar');
    expect($pendiente())->toBe(Marca::mesPasado());
    $id = Marca::pedir('POST', "franquicias/$this->franquicia/regalias", ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 100000])->assertCreated()->json('id');
    expect($pendiente())->toBeNull();
    Marca::pedir('POST', "regalias/$id/anulacion", ['motivo' => 'Recalcular'])->assertNoContent();
    expect($pendiente())->toBe(Marca::mesPasado());
});

it('la regalía preparada conserva sus porcentajes', function () {
    $id = Marca::pedir('POST', "franquicias/$this->franquicia/regalias", ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 100000])->json('id');
    Marca::pedir('PATCH', "franquicias/$this->franquicia", ['regalia_bp' => 900])->assertOk()->assertJsonPath('regalia_bp', 900);

    Marca::pedir('GET', "regalias/$id")->assertJsonPath('regalia_bp', 600)->assertJsonPath('regalia_cent', 6000);
    Marca::pedir('GET', 'mi-marca', quien: 'Franco')->assertJsonPath('marca.regalia_bp', 900);
});

it('compara las franquicias en el periodo', function () {
    Marca::pedir('GET', 'reportes/franquicias', ['desde' => Marca::mesPasado('-01'), 'hasta' => Marca::finDelMesPasado()])->assertOk()->assertJson([
        'datos' => [['nombre' => 'Franquicia Norte', 'venta_neta_cent' => 100000, 'cuentas' => 1, 'ticket_cent' => 100000, 'total_cent' => 8000]],
    ]);
    Marca::pedir('GET', 'reportes/franquicias', ['desde' => '2025-11-01', 'hasta' => '2025-11-30'])->assertJsonPath('datos', []);
});
