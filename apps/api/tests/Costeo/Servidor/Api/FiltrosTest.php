<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Costeo\Ingrediente;
use Tests\Costeo\Servidor\Api\CostosPorApi as Costos;
use Tests\Costeo\Servidor\Cocina;
use Tests\Reportes\Cuenta;

conDosEmpresas();

afterEach(fn () => PersonaActual::olvidar());

beforeEach(function () {
    Costos::equipo($this->a);
    config(['acceso.horas_de_sesion' => 1_000_000]);
    $this->travelTo('2026-12-30 20:00:00');
    $this->centro = $this->a->localId;
    $this->pollo = Costos::insumo();
    $this->arroz = Costos::insumo(['nombre' => 'Arroz', 'modo_descarga' => 'conteo', 'stock_minimo_mil' => 5000000]);
    $this->sal = Costos::insumo(['nombre' => 'Sal', 'modo_descarga' => 'ninguna']);
    $this->avicola = Costos::pedir('POST', 'proveedores', ['razon_social' => 'Avícola', 'dias_credito' => 15])->json('id');
    $this->molino = Costos::proveedor('Molino');
});

function encontrados(string $ruta, array $filtros, string $campo = 'id'): array
{
    return Costos::pedir('GET', $ruta, ['local_id' => test()->centro, ...$filtros])->assertOk()->json("datos.*.$campo");
}

function comprada(int $proveedor, int $insumo, int $precioCent, array $cambios = []): int
{
    return Costos::pedir('POST', 'recepciones', [
        'local_id' => test()->centro, 'proveedor_id' => $proveedor, 'tipo_comprobante' => 'factura', 'doc_proveedor' => 'F001-9',
        'lineas' => [['insumo_id' => $insumo, 'cantidad_compra_mil' => 1000, 'precio_unit_compra_cent' => $precioCent, 'igv_unit_compra_cent' => 0]], ...$cambios,
    ])->assertCreated()->json('id');
}

it('filtra las compras y las cuentas por fecha, vencimiento, proveedor, estado e importe', function () {
    $cara = comprada($this->avicola, $this->pollo, 9000);
    $pagada = comprada($this->molino, $this->arroz, 1000, ['tipo_comprobante' => 'boleta']);
    $regalo = comprada($this->molino, $this->sal, 0);
    $cuenta = fn (int $compra): int => Costos::pedir('GET', "recepciones/$compra")->json('cuenta.id');
    [$deLaCara, $deLaPagada] = [$cuenta($cara), $cuenta($pagada)];
    Costos::pedir('POST', "cuentas-por-pagar/$deLaPagada/pagos", ['monto_cent' => 1000, 'forma' => 'yape'])->assertSuccessful();

    $casos = [
        [['estado' => 'por_pagar'], [$cara], [$deLaCara]],
        [['estado' => 'pagada'], [$pagada], [$deLaPagada]],
        [['estado' => 'vencida'], [], []],
        [['vence_desde' => '2027-01-10'], [$cara], [$deLaCara]],
        [['vence_hasta' => '2027-01-10'], [$pagada], [$deLaPagada]],
        [['importe_desde' => '5000'], [$cara], [$deLaCara]],
        [['importe_desde' => '1', 'importe_hasta' => '5000'], [$pagada], [$deLaPagada]],
        [['proveedor_id' => $this->avicola], [$cara], [$deLaCara]],
        [['desde' => '2099-01-01'], [], []],
        [['hasta' => '2020-01-01'], [], []],
    ];
    foreach ($casos as [$filtros, $compras, $cuentas]) {
        expect(encontrados('recepciones', $filtros))->toBe($compras, json_encode($filtros))
            ->and(encontrados('cuentas-por-pagar', $filtros))->toBe($cuentas, json_encode($filtros));
    }
    expect(encontrados('recepciones', ['tipo_comprobante' => 'boleta']))->toBe([$pagada])
        ->and(encontrados('recepciones', ['estado' => 'sin_cuenta']))->toBe([$regalo])
        ->and(encontrados('recepciones', [], 'estado'))->toEqualCanonicalizing(['por_pagar', 'pagada', null]);

    $this->travelTo('2027-01-20 20:00:00');
    expect(encontrados('recepciones', ['estado' => 'vencida']))->toBe([$cara])->and(encontrados('cuentas-por-pagar', ['estado' => 'vencida']))->toBe([$deLaCara]);
});

it('filtra las órdenes por entrega, importe, proveedor, estado y fecha', function () {
    $ordenar = fn (int $proveedor, string $entrega, int $precioCent): int => Costos::pedir('POST', 'ordenes-compra', [
        'local_id' => $this->centro, 'proveedor_id' => $proveedor, 'entrega_en' => $entrega,
        'lineas' => [['insumo_id' => $this->pollo, 'cantidad_compra_mil' => 2000, 'precio_unit_cent' => $precioCent]],
    ])->assertCreated()->json('id');
    $pronto = $ordenar($this->avicola, '2027-01-02', 1000);
    $luego = $ordenar($this->molino, '2027-01-20', 5000);
    Costos::pedir('POST', "ordenes-compra/$luego/cancelacion", ['motivo' => 'Ya no'])->assertNoContent();

    expect(encontrados('ordenes-compra', ['entrega_hasta' => '2027-01-10']))->toBe([$pronto])
        ->and(encontrados('ordenes-compra', ['entrega_desde' => '2027-01-10']))->toBe([$luego])
        ->and(encontrados('ordenes-compra', ['importe_hasta' => '2000']))->toBe([$pronto])
        ->and(encontrados('ordenes-compra', ['importe_desde' => '2001']))->toBe([$luego])
        ->and(encontrados('ordenes-compra', ['proveedor_id' => $this->avicola]))->toBe([$pronto])
        ->and(encontrados('ordenes-compra', ['estado' => 'cancelada']))->toBe([$luego])
        ->and(encontrados('ordenes-compra', ['desde' => '2099-01-01']))->toBe([]);
});

it('filtra los insumos y el stock por tipo de descarga, estado y proveedor', function () {
    comprada($this->avicola, $this->pollo, 1000);
    comprada($this->molino, $this->arroz, 1000);
    Costos::pedir('POST', 'mermas', ['local_id' => $this->centro, 'insumo_id' => $this->sal, 'cantidad_mil' => 1000, 'causa' => 'dano'])->assertCreated();

    foreach (['insumos', 'existencias'] as $ruta) {
        expect(encontrados($ruta, ['modo_descarga' => 'conteo'], 'nombre'))->toBe(['Arroz'])
            ->and(encontrados($ruta, ['proveedor_id' => $this->avicola], 'nombre'))->toBe(['Pollo']);
    }
    expect(encontrados('existencias', ['estado' => 'normal'], 'nombre'))->toBe(['Pollo'])
        ->and(encontrados('existencias', ['estado' => 'bajo_minimo'], 'nombre'))->toBe(['Arroz'])
        ->and(encontrados('existencias', ['estado' => 'negativo'], 'nombre'))->toBe(['Sal']);
});

it('filtra los movimientos sin alterar el saldo de cada momento', function () {
    comprada($this->avicola, $this->pollo, 1000);
    Costos::pedir('POST', 'mermas', ['local_id' => $this->centro, 'insumo_id' => $this->pollo, 'cantidad_mil' => 200000, 'causa' => 'dano'])->assertCreated();

    expect(encontrados("insumos/$this->pollo/kardex", ['tipo' => 'merma'], 'saldo_mil'))->toBe([800000])
        ->and(encontrados("insumos/$this->pollo/kardex", ['tipo' => 'compra'], 'saldo_mil'))->toBe([1000000])
        ->and(encontrados("insumos/$this->pollo/kardex", ['desde' => '2026-12-30', 'hasta' => '2026-12-30'], 'tipo'))->toHaveCount(2)
        ->and(encontrados("insumos/$this->pollo/kardex", ['desde' => '2026-12-31'], 'tipo'))->toBe([]);
});

it('filtra las mermas por clase, causa, insumo y persona', function () {
    $merma = fn (int $insumo, string $causa, string $quien): string => Costos::pedir('POST', 'mermas', ['local_id' => $this->centro, 'insumo_id' => $insumo, 'cantidad_mil' => 1000, 'causa' => $causa], $quien)->assertCreated()->json('id');
    $una = $merma($this->pollo, 'dano', 'Ana');
    $otra = $merma($this->arroz, 'robo', 'Sara');
    [$sara, $servida] = Tenancy::ejecutarComo($this->a->id, function (): array {
        $quien = DB::table('usuario')->where('nombre', 'Sara')->value('id');
        $linea = Cuenta::cobrada($this->centro, '2026-12-30', '2026-12-30 19:00+00')->con(null, 'Chicha', 1, 1000, 0);
        Cuenta::anularItem($this->centro, $linea, $quien, 'demora');
        Cuenta::guardar('merma', ['id' => $id = (string) Str::uuid(), 'local_id' => $this->centro, 'clase' => 'servicio', 'insumo_id' => $this->sal, 'cantidad_mil' => 1000, 'costo_cent' => 300,
            'causa' => 'demora', 'item_anulacion_id' => DB::table('item_anulacion')->value('id'), 'registrado_por' => $quien, 'ocurrido_en' => '2026-12-30 19:00+00']);

        return [$quien, $id];
    });

    expect(encontrados('mermas', ['clase' => 'almacen']))->toEqualCanonicalizing([$una, $otra])
        ->and(encontrados('mermas', ['clase' => 'servicio']))->toBe([$servida])
        ->and(encontrados('mermas', ['causa' => 'dano']))->toBe([$una])
        ->and(encontrados('mermas', ['insumo_id' => $this->arroz]))->toBe([$otra])
        ->and(encontrados('mermas', ['registrado_por' => $sara]))->toEqualCanonicalizing([$otra, $servida]);
    Costos::pedir('GET', 'reportes/mermas', ['local_id' => $this->centro])->assertJsonPath('por_clase.2', ['clase' => 'servicio', 'registros' => 1, 'costo_cent' => 300, 'parte_bp' => 10000]);
});

it('filtra los conteos por estado, persona y fecha, y las producciones por preparación', function () {
    $conteo = Costos::pedir('POST', 'conteos', ['local_id' => $this->centro])->assertCreated()->json('id');
    expect(encontrados('conteos', ['estado' => 'contando']))->toBe([$conteo])->and(encontrados('conteos', ['estado' => 'cerrado']))->toBe([]);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('inventario_fisico')->where('id', $conteo)->update(['declarado_en' => now()]));
    expect(encontrados('conteos', ['estado' => 'contando']))->toBe([])->and(encontrados('conteos', ['estado' => 'por_revisar']))->toBe([$conteo])
        ->and(encontrados('conteos', ['desde' => '2099-01-01']))->toBe([])->and(encontrados('conteos', ['iniciado_por' => 999999]))->toBe([]);

    $masa = Costos::insumo(['nombre' => 'Aderezo', 'es_preparacion' => true]);
    Costos::pedir('POST', "insumos/$masa/receta", ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 1000000]], 'rendimiento_mil' => 800000])->assertCreated();
    Costos::pedir('POST', 'producciones', ['local_id' => $this->centro, 'insumo_id' => $masa, 'tandas_mil' => 1000, 'producido_mil' => 800000])->assertCreated();
    expect(encontrados('producciones', ['insumo_id' => $masa], 'insumo'))->toBe(['Aderezo'])
        ->and(encontrados('producciones', ['insumo_id' => $this->pollo]))->toBe([])->and(encontrados('producciones', ['desde' => '2026-12-31']))->toBe([]);
});

it('rechaza un filtro que no existe', function (string $ruta, array $filtro) {
    Costos::pedir('GET', $ruta, ['local_id' => $this->centro, ...$filtro])->assertUnprocessable()->assertJsonStructure(['campos' => [array_key_first($filtro)]]);
})->with([
    ['recepciones', ['estado' => 'x']], ['recepciones', ['vence_desde' => 'ayer']], ['cuentas-por-pagar', ['importe_desde' => '-1']], ['ordenes-compra', ['entrega_hasta' => '1/2/27']],
    ['mermas', ['clase' => 'x']], ['conteos', ['estado' => 'x']], ['existencias', ['estado' => 'x']], ['insumos', ['modo_descarga' => 'x']], ['producciones', ['insumo_id' => 'x']],
]);

it('la merma de preparación sale del rendimiento de lo vendido y de lo producido', function () {
    comprada($this->avicola, $this->pollo, 1000);
    PersonaActual::fijar(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('usuario')->where('nombre', 'Ana')->value('id')));
    Tenancy::ejecutarComo($this->a->id, function () {
        $plato = Cocina::plato('Brasa', Cocina::categoria('Fondos'), [new Ingrediente($this->pollo, 100000, 8000)]);
        $version = DB::table('receta_version')->join('receta', 'receta.id', 'receta_version.receta_id')->where('receta.producto_id', $plato)->value('receta_version.id');
        $cuenta = Cuenta::cobrada($this->centro, '2026-12-30', '2026-12-30 19:00+00');
        $cuenta->con($plato, 'Brasa', 4, 4000, 420, datos: ['receta_version_id' => $version]);
        $cuenta->con($plato, 'Brasa', 9, 4000, 420, datos: ['receta_version_id' => $version, 'anulado_en' => '2026-12-30 19:00+00']);
    });
    $preparacion = fn (array $dias = []) => Costos::pedir('GET', 'reportes/mermas', ['local_id' => $this->centro, ...$dias])->assertOk()->json('por_clase.0.costo_cent');
    expect($preparacion())->toBe(100)->and($preparacion(['desde' => '2026-12-31', 'hasta' => '2026-12-31']))->toBe(0);

    $masa = Costos::insumo(['nombre' => 'Aderezo', 'es_preparacion' => true]);
    Costos::pedir('POST', "insumos/$masa/receta", ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 160000, 'rendimiento_bp' => 8000]], 'rendimiento_mil' => 100000])->assertCreated();
    Costos::pedir('POST', 'producciones', ['local_id' => $this->centro, 'insumo_id' => $masa, 'tandas_mil' => 1000, 'producido_mil' => 100000])->assertCreated();
    expect($preparacion())->toBe(140);
});
