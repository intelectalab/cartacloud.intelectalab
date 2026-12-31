<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Tests\Carta\CartaDePrueba;
use Tests\Costeo\Servidor\Api\CostosPorApi as Costos;
use Tests\Costeo\Servidor\Cocina;

conDosEmpresas();

beforeEach(function () {
    $this->surco = Costos::equipo($this->a);
    $this->centro = $this->a->localId;
    $this->carta = CartaDePrueba::crear($this->a);
    $this->pollo = Costos::insumo();
    Costos::pedir('POST', "productos/{$this->carta['productoId']}/receta", ['ingredientes' => [['insumo_id' => $this->pollo, 'cantidad_neta_mil' => 200000]]])->assertCreated();
});

it('muestra el margen de cada plato por local y lista de precios', function () {
    Costos::comprar($this->centro, $this->pollo, 1200)->assertCreated();
    $lista = Costos::pedir('POST', 'listas-precio', ['nombre' => 'Delivery', 'canal' => 'delivery'])->assertCreated()->json('id');
    Costos::pedir('POST', "listas-precio/$lista/precios", ['producto_id' => $this->carta['productoId'], 'precio_cent' => 7000])->assertCreated();

    $salon = Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro])->assertOk()
        ->assertJsonPath('lista_precio_id', $this->carta['listaId'])->assertJsonFragment(['id' => $lista, 'nombre' => 'Delivery'])->json('platos.0');
    expect($salon)->toMatchArray(['nombre' => 'Lomo saltado', 'categoria' => 'Fondos', 'precio_cent' => 3500, 'costo_cent' => 240, 'sin_costo' => [], 'con_receta' => true])
        ->and($salon['margen_bp'])->toBeGreaterThan(9000)->and($salon['contribucion_cent'])->toBe($salon['valor_venta_cent'] - 240);
    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro, 'lista_precio_id' => $lista])->assertJsonPath('platos.0.precio_cent', 7000);
    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->surco])->assertJsonPath('platos.0.margen_bp', null)->assertJsonPath('platos.0.sin_costo', ['Pollo']);
});

it('el margen es de quien ve costos en ese local', function () {
    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->surco], 'Nora')->assertOk();
    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro], 'Nora')->assertForbidden();
    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro], 'Sara')->assertForbidden();
    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro, 'lista_precio_id' => CartaDePrueba::crear($this->b)['listaId']])->assertUnprocessable();
});

it('un precio programado no cuenta hasta que empieza', function () {
    Costos::pedir('POST', "listas-precio/{$this->carta['listaId']}/precios", ['producto_id' => $this->carta['productoId'], 'precio_cent' => 9900, 'vigente_desde' => now()->addMinute()->format('Y-m-d\TH:i:sP')])->assertCreated();

    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro])->assertJsonPath('platos.0.precio_cent', 3500);
});

it('no usa un precio anulado', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('precio')->insert([
        'tenant_id' => $this->a->id, 'lista_precio_id' => $this->carta['listaId'], 'producto_id' => $this->carta['productoId'], 'precio_cent' => 9900,
        'vigente_desde' => '2026-02-01', 'anulado_en' => '2026-01-15', 'anulado_motivo' => 'Error',
    ]));

    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro])->assertJsonPath('platos.0.precio_cent', 3500);
});

it('sin régimen de impuestos lo dice', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('empresa_regimen')->update(['vigente_desde' => '2030-01-01']));

    Costos::pedir('GET', 'reportes/margen-carta', ['local_id' => $this->centro])->assertUnprocessable();
    Costos::comprar($this->centro, $this->pollo, 1000)->assertCreated();
    Costos::comprar($this->centro, $this->pollo, 2000)->assertCreated()->assertJsonPath('alertas.0.platos', []);
});

it('clasifica la carta del periodo y separa lo que no se puede comparar', function () {
    [$otro, $nuevo] = Tenancy::ejecutarComo($this->a->id, function () {
        $otro = Cocina::plato('Chaufa', $this->carta['categoriaId']);
        $nuevo = Cocina::plato('Tallarín', $this->carta['categoriaId']);
        DB::table('precio')->insert(array_map(fn (int $id) => ['tenant_id' => $this->a->id, 'lista_precio_id' => $this->carta['listaId'], 'producto_id' => $id, 'precio_cent' => 1000, 'vigente_desde' => '2026-01-01'], [$otro, $nuevo]));
        Cocina::vender($this->centro, $this->carta['productoId'], 10, 3000, 1000000, '2026-12-10');
        Cocina::vender($this->centro, $otro, 2, 1000, 500000, '2026-12-10');

        return [$otro, $nuevo];
    });
    $periodo = ['local_id' => $this->centro, 'desde' => '2026-12-01', 'hasta' => '2026-12-31'];

    $menu = Costos::pedir('GET', 'reportes/ingenieria-menu', [...$periodo, 'categoria_id' => $this->carta['categoriaId']])->assertOk();
    $platos = collect($menu->json('platos'))->keyBy('producto_id');
    expect($platos[$this->carta['productoId']])->toMatchArray(['nombre' => 'Lomo saltado', 'unidades_mil' => 10000, 'contribucion_unit_cent' => 2000, 'contribucion_total_cent' => 20000, 'cuadrante' => 'estrella'])
        ->and($platos[$otro]['cuadrante'])->toBe('perro')
        ->and($platos[$nuevo])->toMatchArray(['unidades_mil' => 0, 'contribucion_unit_cent' => null, 'cuadrante' => null])
        ->and($menu->json('categorias'))->toBe([['id' => $this->carta['categoriaId'], 'nombre' => 'Fondos']])
        ->and($menu->json('umbral_contribucion_cent'))->toBe(1750);
    Costos::pedir('GET', 'reportes/ingenieria-menu', $periodo)->assertOk()->assertJsonCount(3, 'platos');
    Costos::pedir('GET', 'reportes/ingenieria-menu', [...$periodo, 'local_id' => $this->surco])->assertOk()->assertJsonPath('umbral_contribucion_cent', null);
    Costos::pedir('GET', 'reportes/ingenieria-menu', [...$periodo, 'categoria_id' => 999999])->assertOk()->assertJsonCount(0, 'platos');
    Costos::pedir('GET', 'reportes/ingenieria-menu', $periodo, 'Nora')->assertForbidden();
    Costos::pedir('GET', 'reportes/ingenieria-menu', $periodo, 'Sara')->assertForbidden();
    Costos::pedir('GET', 'reportes/ingenieria-menu', [...$periodo, 'desde' => '2027-01-01'])->assertUnprocessable();
});
