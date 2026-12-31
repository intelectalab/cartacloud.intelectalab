<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Costeo\Calendario;
use Tests\Carta\CartaDePrueba;
use Tests\Costeo\Servidor\Api\CostosPorApi as Costos;

conDosEmpresas();

beforeEach(function () {
    $this->surco = Costos::equipo($this->a);
    $this->centro = $this->a->localId;
    $this->pollo = Costos::insumo(['stock_minimo_mil' => 2000000]);
});

it('recibe una compra, mueve el stock y avisa con qué compara', function () {
    $plato = CartaDePrueba::crear($this->a)['productoId'];
    Costos::pedir('POST', "productos/$plato/receta", ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 200000]]])->assertCreated();
    $proveedor = Costos::proveedor();
    Costos::comprar($this->centro, $this->pollo, 1850, proveedorId: $proveedor)->assertCreated()->assertJsonPath('alertas', [])->assertJsonPath('total_cent', 18500);
    Costos::comprar($this->surco, $this->pollo, 1000, proveedorId: $proveedor)->assertCreated();
    $id = Costos::comprar($this->centro, $this->pollo, 2100, 2000, $proveedor)->assertCreated()
        ->assertJsonPath('alertas.0.nombre', 'Pollo')->assertJsonPath('alertas.0.variacion_bp', 1351)
        ->assertJsonPath('alertas.0.platos.0.nombre', 'Lomo saltado')->json('id');

    $compra = Costos::pedir('GET', "recepciones/$id")->assertOk()->assertJsonPath('proveedor', 'Avícola San Juan')->assertJsonPath('recibido_por', 'Ana')
        ->assertJsonPath('lineas.0.variacion_precio_bp', 1351)->assertJsonPath('lineas.0.unidad_compra', 'kg')->assertJsonPath('lineas.0.cantidad_compra_mil', 2000);
    expect($compra->json('alertas.0.platos.0.margen_despues_bp'))->toBeLessThan($compra->json('alertas.0.platos.0.margen_antes_bp'));

    Costos::pedir('POST', "productos/$plato/receta", ['ingredientes' => [
        ['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 200000], ['insumo_id' => Costos::insumo(['nombre' => 'Limón']), 'cantidad_neta_mil' => 20000],
    ]])->assertCreated();
    Costos::pedir('GET', "recepciones/$id")->assertJsonPath('alertas.0.platos.0.nombre', 'Lomo saltado')
        ->assertJsonPath('alertas.0.platos.0.margen_antes_bp', null)->assertJsonPath('alertas.0.platos.0.margen_despues_bp', null);

    $lista = Costos::pedir('GET', 'recepciones', ['local_id' => $this->centro])->assertOk()->json('datos');
    expect(array_column($lista, 'total_cent'))->toBe([4200, 18500])->and($lista[0])->toMatchArray(['proveedor' => 'Avícola San Juan', 'lineas' => 1])
        ->and(Costos::bitacora('compra.'))->toBe(['compra.recibir', 'compra.recibir', 'compra.recibir']);
});

it('propone el crédito fiscal y deja cambiarlo por línea', function () {
    $linea = ['insumo_id' => $this->pollo, 'cantidad_compra_mil' => 1000, 'precio_unit_compra_cent' => 11800, 'igv_unit_compra_cent' => 1800];
    $comprar = fn (array $linea) => Costos::pedir('POST', 'recepciones', ['local_id' => $this->centro, 'proveedor_id' => Costos::proveedor(), 'tipo_comprobante' => 'factura', 'lineas' => [$linea]])->assertCreated();

    $comprar($linea)->assertJsonPath('lineas.0.costo_unit_compra_cent', 10000)->assertJsonPath('lineas.0.da_credito_fiscal', true);
    $comprar([...$linea, 'da_credito_fiscal' => false])->assertJsonPath('lineas.0.costo_unit_compra_cent', 11800);
});

it('cada local solo ve y registra sus compras', function () {
    $proveedor = Costos::proveedor();
    $deCentro = Costos::comprar($this->centro, $this->pollo, 1000, proveedorId: $proveedor)->json('id');

    Costos::comprar($this->surco, $this->pollo, 1000, proveedorId: $proveedor, quien: 'Nora')->assertCreated();
    Costos::comprar($this->centro, $this->pollo, 1000, proveedorId: $proveedor, quien: 'Nora')->assertForbidden();
    Costos::comprar($this->centro, $this->pollo, 1000, proveedorId: $proveedor, quien: 'Sara')->assertForbidden();
    Costos::pedir('GET', "recepciones/$deCentro", quien: 'Nora')->assertForbidden();
    Costos::pedir('GET', 'recepciones', ['local_id' => $this->centro], 'Nora')->assertForbidden();
    Costos::pedir('GET', 'recepciones', ['local_id' => $this->b->localId])->assertUnprocessable();
    Costos::pedir('GET', 'recepciones')->assertUnprocessable()->assertJsonStructure(['campos' => ['local_id']]);
});

it('rechaza una compra sin insumos o con datos imposibles', function (array $cambios, string $campo) {
    Costos::pedir('POST', 'recepciones', [
        'local_id' => $this->centro, 'proveedor_id' => Costos::proveedor(), 'tipo_comprobante' => 'boleta',
        'lineas' => [['insumo_id' => $this->pollo, 'cantidad_compra_mil' => 1000, 'precio_unit_compra_cent' => 100, 'igv_unit_compra_cent' => 0]], ...$cambios,
    ])->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
})->with([
    'sin insumos' => [['lineas' => []], 'lineas'],
    'comprobante desconocido' => [['tipo_comprobante' => 'recibo'], 'tipo_comprobante'],
    'sin proveedor' => [['proveedor_id' => null], 'proveedor_id'],
]);

it('muestra las existencias del local y lo que falta comprar', function () {
    $arroz = Costos::insumo(['nombre' => 'Arroz']);
    Costos::comprar($this->centro, $arroz, 400, 5000)->assertCreated();
    Costos::comprar($this->centro, $this->pollo, 1000, 1000)->assertCreated();
    $aqui = ['local_id' => $this->centro];

    Costos::pedir('GET', 'existencias', $aqui)->assertOk()->assertJsonPath('datos.0', [
        'id' => $arroz, 'nombre' => 'Arroz', 'unidad_consumo' => 'g', 'unidad_compra' => 'kg', 'factor_conversion' => 1000, 'stock_minimo_mil' => null,
        'cantidad_mil' => 5000000, 'estado' => 'normal', 'costo_promedio_mc' => 400, 'valor_cent' => 2000,
    ])->assertJsonPath('datos.1.estado', 'bajo_minimo');
    expect(array_column(Costos::pedir('GET', 'existencias', [...$aqui, 'por_comprar' => 'true'])->json('datos'), 'nombre'))->toBe(['Pollo'])
        ->and(array_column(Costos::pedir('GET', 'existencias', [...$aqui, 'q' => 'arr'])->json('datos'), 'nombre'))->toBe(['Arroz']);
    Costos::pedir('GET', 'reportes/existencias', $aqui)->assertOk()->assertExactJson(['insumos' => 2, 'por_comprar' => 1, 'en_negativo' => 0, 'valor_cent' => 3000, 'por_modo' => [
        ['modo' => 'receta', 'insumos' => 2, 'ejemplos' => ['Arroz', 'Pollo']], ['modo' => 'conteo', 'insumos' => 0, 'ejemplos' => []], ['modo' => 'ninguna', 'insumos' => 0, 'ejemplos' => []],
    ]]);
    Costos::pedir('GET', 'existencias', ['local_id' => $this->surco])->assertJsonPath('datos.0.cantidad_mil', 0);
});

it('quien no ve costos ve cantidades sin importes', function () {
    Costos::comprar($this->centro, $this->pollo, 1000, 1000)->assertCreated();
    $aqui = ['local_id' => $this->centro];

    Costos::pedir('GET', 'existencias', $aqui, 'Sara')->assertOk()->assertJsonPath('datos.0.cantidad_mil', 1000000)
        ->assertJsonPath('datos.0.costo_promedio_mc', null)->assertJsonPath('datos.0.valor_cent', null);
    Costos::pedir('GET', 'reportes/existencias', $aqui, 'Sara')->assertJsonPath('valor_cent', null);
    Costos::pedir('GET', "insumos/$this->pollo/kardex", $aqui, 'Sara')->assertOk()->assertJsonPath('datos.0.costo_unit_mc', null);
    Costos::pedir('GET', 'existencias', $aqui, 'Coco')->assertForbidden();
    Costos::pedir('GET', 'existencias', ['local_id' => $this->surco], 'Sara')->assertForbidden();
    Costos::pedir('GET', "insumos/$this->pollo/kardex", ['local_id' => $this->surco], 'Sara')->assertForbidden();
});

it('el kardex va por páginas y conserva el saldo de cada momento', function () {
    foreach ([1000, 2000, 3000] as $cantidad) {
        Costos::comprar($this->centro, $this->pollo, 1000, $cantidad)->assertCreated();
    }
    Tenancy::ejecutarComo($this->a->id, fn () => DB::statement("update movimiento_inventario set creado_en = creado_en + cantidad_mil / 1000000 * interval '1 second'"));
    $aqui = ['local_id' => $this->centro, 'limite' => 2];

    $primera = Costos::pedir('GET', "insumos/$this->pollo/kardex", $aqui)->assertOk();
    $segunda = Costos::pedir('GET', "insumos/$this->pollo/kardex", [...$aqui, 'cursor' => $primera->json('siguiente_cursor')])->assertOk();
    expect(array_column($primera->json('datos'), 'saldo_mil'))->toBe([6000000, 3000000])
        ->and($segunda->json('datos.0'))->toMatchArray(['tipo' => 'compra', 'cantidad_mil' => 1000000, 'saldo_mil' => 1000000, 'costo_unit_mc' => 1000])
        ->and($segunda->json('siguiente_cursor'))->toBeNull();
});

it('registra mermas de almacén y las suma por periodo', function () {
    Costos::comprar($this->centro, $this->pollo, 1000)->assertCreated();
    $merma = ['local_id' => $this->centro, 'insumo_id' => $this->pollo, 'cantidad_mil' => 500000, 'causa' => 'vencimiento'];

    Costos::pedir('POST', 'mermas', $merma, 'Sara')->assertCreated();
    Costos::pedir('POST', 'mermas', [...$merma, 'causa' => 'otro'])->assertUnprocessable()->assertJsonStructure(['campos' => ['detalle']]);
    Costos::pedir('POST', 'mermas', [...$merma, 'causa' => 'otro', 'detalle' => 'Se cayó'])->assertCreated();
    Costos::pedir('POST', 'mermas', [...$merma, 'local_id' => $this->surco], 'Sara')->assertForbidden();

    $aqui = ['local_id' => $this->centro];
    expect(collect(Costos::pedir('GET', 'mermas', $aqui)->assertOk()->assertJsonCount(2, 'datos')->json('datos'))->firstWhere('causa', 'otro'))->toMatchArray([
        'clase' => 'almacen', 'causa' => 'otro', 'detalle' => 'Se cayó', 'insumo' => 'Pollo', 'unidad_consumo' => 'g',
        'cantidad_mil' => 500000, 'costo_cent' => 500, 'registrado_por' => 'Ana',
    ]);
    Costos::pedir('GET', 'mermas', $aqui, 'Sara')->assertJsonPath('datos.0.costo_cent', null);
    Costos::pedir('GET', 'mermas', [...$aqui, 'desde' => '2020-01-01', 'hasta' => '2020-01-31'])->assertJsonCount(0, 'datos');
    $hoy = Tenancy::ejecutarComo($this->a->id, fn () => Calendario::diaOperativo($this->centro));
    Costos::pedir('GET', 'reportes/mermas', [...$aqui, 'desde' => $hoy, 'hasta' => $hoy])->assertOk()->assertExactJson(['registros' => 2, 'costo_cent' => 1000, 'por_clase' => [
        ['clase' => 'preparacion', 'registros' => null, 'costo_cent' => 0, 'parte_bp' => 0],
        ['clase' => 'almacen', 'registros' => 2, 'costo_cent' => 1000, 'parte_bp' => 10000],
        ['clase' => 'servicio', 'registros' => 0, 'costo_cent' => 0, 'parte_bp' => 0],
    ]]);
    Costos::pedir('GET', 'reportes/mermas', $aqui, 'Sara')->assertJsonPath('costo_cent', null)->assertJsonPath('por_clase.*.costo_cent', [null, null, null])->assertJsonPath('por_clase.*.parte_bp', [null, null, null]);
    Costos::pedir('GET', 'existencias', $aqui)->assertJsonPath('datos.0.cantidad_mil', 9000000);
});

it('registra la producción de una preparación y la lista', function () {
    $masa = Costos::insumo(['nombre' => 'Aderezo', 'es_preparacion' => true]);
    $producir = ['local_id' => $this->centro, 'insumo_id' => $masa, 'tandas_mil' => 2000, 'producido_mil' => 1500000];
    Costos::comprar($this->centro, $this->pollo, 1000)->assertCreated();
    Costos::pedir('POST', 'producciones', $producir)->assertConflict()->assertJsonPath('codigo', 'preparacion_sin_receta');
    Costos::pedir('POST', "insumos/$masa/receta", ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 1000000]], 'rendimiento_mil' => 800000])->assertCreated();

    Costos::pedir('POST', 'producciones', $producir, 'Sara')->assertCreated();
    Costos::pedir('POST', 'producciones', [...$producir, 'local_id' => $this->surco], 'Sara')->assertForbidden();

    Costos::pedir('GET', 'producciones', ['local_id' => $this->centro])->assertOk()->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0.insumo', 'Aderezo')->assertJsonPath('datos.0.cantidad_mil', 1500000);
    expect(array_column(Costos::pedir('GET', 'existencias', ['local_id' => $this->centro])->json('datos'), 'cantidad_mil'))->toBe([1500000, 8000000]);
});

it('el conteo es ciego hasta declararlo y luego ajusta con causa', function () {
    Costos::comprar($this->centro, $this->pollo, 1000)->assertCreated();
    $id = Costos::pedir('POST', 'conteos', ['local_id' => $this->centro], 'Sara')->assertCreated()->json('id');
    Costos::pedir('POST', 'conteos', ['local_id' => $this->centro])->assertConflict()->assertJsonPath('codigo', 'conteo_en_curso');
    Costos::pedir('POST', "conteos/$id/anotaciones", ['lineas' => [['insumo_id' => $this->pollo, 'contado_mil' => 9500000]]], 'Sara')->assertNoContent();

    $ciego = Costos::pedir('GET', "conteos/$id", quien: 'Sara')->assertOk()->assertJsonPath('estado', 'contando')->assertJsonPath('declarado_en', null);
    expect($ciego->json('lineas.0'))->toBe(['insumo_id' => $this->pollo, 'nombre' => 'Pollo', 'unidad_consumo' => 'g', 'contado_mil' => 9500000, 'diferencia_mil' => null, 'valor_cent' => null, 'causa' => null]);
    Costos::pedir('POST', "conteos/$id/cierre", ['causas' => []])->assertConflict()->assertJsonPath('codigo', 'conteo_sin_declarar');

    Costos::pedir('POST', "conteos/$id/declaracion", quien: 'Sara')->assertNoContent();
    Costos::pedir('GET', "conteos/$id")->assertJsonPath('lineas.0.diferencia_mil', -500000)->assertJsonPath('lineas.0.valor_cent', -500);
    Costos::pedir('GET', "conteos/$id", quien: 'Sara')->assertJsonPath('lineas.0.diferencia_mil', -500000)->assertJsonPath('lineas.0.valor_cent', null);
    Costos::pedir('POST', "conteos/$id/cierre", ['causas' => []])->assertUnprocessable();
    Costos::pedir('POST', "conteos/$id/cierre", ['causas' => [['insumo_id' => $this->pollo, 'causa' => 'Se usó de más']]], 'Sara')->assertNoContent();

    Costos::pedir('GET', "conteos/$id")->assertJsonPath('estado', 'cerrado')->assertJsonPath('lineas.0.causa', 'Se usó de más');
    Costos::pedir('GET', 'conteos', ['local_id' => $this->centro])->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.iniciado_por', 'Sara');
    Costos::pedir('GET', 'existencias', ['local_id' => $this->centro])->assertJsonPath('datos.0.cantidad_mil', 9500000);
});

it('un conteo de otro local no se ve ni se toca', function () {
    $id = Costos::pedir('POST', 'conteos', ['local_id' => $this->surco])->assertCreated()->json('id');

    Costos::pedir('GET', "conteos/$id", quien: 'Sara')->assertForbidden();
    Costos::pedir('POST', "conteos/$id/anotaciones", ['lineas' => [['insumo_id' => $this->pollo, 'contado_mil' => 1]]], 'Sara')->assertForbidden();
    Costos::pedir('POST', "conteos/$id/declaracion", quien: 'Sara')->assertForbidden();
    Costos::pedir('POST', 'conteos', ['local_id' => $this->surco], 'Sara')->assertForbidden();
    Costos::pedir('GET', 'conteos', ['local_id' => $this->surco], 'Sara')->assertForbidden();
});
