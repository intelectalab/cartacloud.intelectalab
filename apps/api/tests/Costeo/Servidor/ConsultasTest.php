<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Costeo\AdministrarRecetas;
use Pos\Application\Costeo\RegistrarMerma;
use Pos\Domain\Costeo\CausaDeMerma;
use Pos\Domain\Costeo\Cuadrante;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Costeo\CartaConCostos;
use Pos\Infrastructure\Costeo\EstadoDeStock;
use Pos\Infrastructure\Costeo\MenuDelPeriodo;
use Pos\Infrastructure\Costeo\StockDelLocal;
use Tests\Costeo\Servidor\Cocina;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->local = $this->a->localId;
    PersonaActual::fijar(Equipo::persona('luis', RolDeFabrica::Dueno));
    $this->fondos = Cocina::categoria('Fondos');
    $this->pollo = Cocina::insumo('Pollo', minimoMil: 2000000);
    DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01']);
});
afterEach(fn () => PersonaActual::olvidar());

it('muestra el costo y el margen de cada plato con el precio y la tasa vigentes', function () {
    Cocina::comprar($this->local, $this->pollo, 10000, 1200);
    $brasa = Cocina::plato('Brasa', $this->fondos, [new Ingrediente($this->pollo, 200000, 7700)]);
    $sinReceta = Cocina::plato('Gaseosa', $this->fondos);
    $lista = Cocina::lista([$brasa => 2210, $sinReceta => 500]);

    [$fila, $otra] = app(CartaConCostos::class)->listar($this->local, $lista, '2026-12-30');

    expect([$fila->productoId, $fila->precioCent, $fila->valorVentaCent, $fila->costoMc, $fila->sinCosto])->toBe([$brasa, 2210, 2000, 311688, []])
        ->and([$fila->margen->contribucionCent, $fila->margen->margenBp])->toBe([1688, 8442])
        ->and([$otra->productoId, $otra->costoMc, $otra->margen])->toBe([$sinReceta, null, null])
        ->and(app(CartaConCostos::class)->listar($this->local, $lista, '2027-01-01')[0]->valorVentaCent)->toBe(1922);
});

it('calcula con la última versión de la receta', function () {
    Cocina::comprar($this->local, $this->pollo, 10000, 1200);
    $brasa = Cocina::plato('Brasa', $this->fondos, [new Ingrediente($this->pollo, 200000, 10000)]);
    $ultima = app(AdministrarRecetas::class)->guardarDePlato($brasa, [new Ingrediente($this->pollo, 300000, 10000)]);

    $fila = app(CartaConCostos::class)->listar($this->local, Cocina::lista([$brasa => 2210]), '2026-12-30')[0];

    expect([$fila->versionDeRecetaId, $fila->costoMc])->toBe([$ultima, 360000]);
});

it('no da margen a un plato con insumos sin costo', function () {
    $brasa = Cocina::plato('Brasa', $this->fondos, [new Ingrediente($this->pollo, 200000, 7700)]);

    $fila = app(CartaConCostos::class)->listar($this->local, Cocina::lista([$brasa => 2210]), '2026-12-30')[0];

    expect([$fila->sinCosto, $fila->margen])->toBe([[$this->pollo], null]);
});

it('usa el último precio que ya entró en vigencia', function () {
    $brasa = Cocina::plato('Brasa', $this->fondos);
    $lista = Cocina::lista([$brasa => 2210]);
    foreach (['2026-06-01' => 2500, '2099-01-01' => 9900] as $desde => $precio) {
        DB::table('precio')->insert(['tenant_id' => $this->a->id, 'lista_precio_id' => $lista, 'producto_id' => $brasa, 'precio_cent' => $precio, 'vigente_desde' => $desde]);
    }

    expect(app(CartaConCostos::class)->listar($this->local, $lista, '2026-12-30')[0]->precioCent)->toBe(2500);
});

it('lista los platos cuyo margen cae cuando sube un insumo', function () {
    Cocina::comprar($this->local, $this->pollo, 10000, 1850);
    $brasa = Cocina::plato('Brasa', $this->fondos, [new Ingrediente($this->pollo, 200000, 7700)]);
    $papa = Cocina::insumo('Papa');
    Cocina::comprar($this->local, $papa, 1000, 300);
    $frita = Cocina::plato('Papas fritas', $this->fondos, [new Ingrediente($papa, 200000, 10000)]);
    $lista = Cocina::lista([$brasa => 2210, $frita => 1105]);

    $platos = app(CartaConCostos::class)->platosCuyoMargenCae($this->local, $lista, '2026-12-30', $this->pollo, 1850, 2200);

    expect(array_map(fn ($plato) => [$plato->productoId, $plato->antes->contribucionCent, $plato->despues->contribucionCent], $platos))
        ->toBe([[$brasa, 1519, 1429]]);
});

it('muestra el stock, su valor y lo que necesita atención', function () {
    $sal = Cocina::insumo('Sal');
    $arroz = Cocina::insumo('Arroz', minimoMil: 1000000);
    Cocina::comprar($this->local, $this->pollo, 1500, 1850);
    Cocina::comprar($this->local, $arroz, 1000, 450);
    app(RegistrarMerma::class)->deAlmacen($this->local, $sal, 1000, CausaDeMerma::Dano);

    $stock = app(StockDelLocal::class);
    $filas = $stock->insumos($this->local)->orderBy('nombre')->get();

    expect($filas->map(fn ($fila) => [$fila->nombre, $fila->cantidad_mil, EstadoDeStock::segun($fila->cantidad_mil, $fila->stock_minimo_mil)])->all())->toBe([
        ['Arroz', 1000000, EstadoDeStock::Normal],
        ['Pollo', 1500000, EstadoDeStock::BajoMinimo],
        ['Sal', -1000, EstadoDeStock::Negativo],
    ])->and($stock->porComprar($stock->insumos($this->local))->orderBy('nombre')->pluck('nombre')->all())->toBe(['Pollo', 'Sal'])
        ->and($stock->resumen($this->local))->toBe(['insumos' => 3, 'por_comprar' => 2, 'en_negativo' => 1, 'valor_cent' => 3225]);
});

it('el kardex lleva el saldo después de cada movimiento', function () {
    Cocina::comprar($this->local, $this->pollo, 5000, 1850);
    app(RegistrarMerma::class)->deAlmacen($this->local, $this->pollo, 1000000, CausaDeMerma::Dano);
    Cocina::comprar($this->local, $this->pollo, 1000, 2000);

    DB::statement("update movimiento_inventario set creado_en = creado_en + case tipo when 'merma' then interval '1 second' else case when cantidad_mil = 1000000 then interval '2 seconds' else interval '0' end end");

    expect(app(StockDelLocal::class)->kardex($this->local, $this->pollo)->orderBy('creado_en')->get()->map(fn ($fila) => [$fila->tipo, $fila->cantidad_mil, $fila->saldo_mil])->all())
        ->toBe([['compra', 5000000, 5000000], ['merma', -1000000, 4000000], ['compra', 1000000, 5000000]]);
});

it('arma la ingeniería de menú con las ventas del periodo', function () {
    [$lomo, $chaufa, $ceviche, $tallarin, $nuevo, $retirado] = array_map(
        fn (string $nombre) => Cocina::plato($nombre, $this->fondos), ['Lomo', 'Chaufa', 'Ceviche', 'Tallarín', 'Nuevo', 'Retirado'],
    );
    Cocina::lista(array_fill_keys([$lomo, $chaufa, $ceviche, $tallarin, $nuevo, $retirado], 1000));
    DB::table('producto')->where('id', $retirado)->update(['activo' => false]);
    Cocina::vender($this->local, $lomo, 100, 3000, 1200000, '2026-12-01');
    Cocina::vender($this->local, $chaufa, 150, 2000, 1000000, '2026-12-15');
    Cocina::vender($this->local, $ceviche, 20, 4000, 1500000, '2026-12-31');
    Cocina::vender($this->local, $tallarin, 30, 1800, 900000, '2026-12-10');
    Cocina::vender($this->local, $lomo, 500, 0, 1200000, '2026-12-10', ['es_cortesia' => true]);
    Cocina::vender($this->local, $lomo, 500, 3000, 1200000, '2026-12-10', ['anulado_en' => '2026-12-10 19:00+00']);
    Cocina::vender($this->local, $lomo, 500, 3000, 1200000, '2026-12-10', estado: 'anulada');
    Cocina::vender($this->local, $lomo, 500, 3000, 1200000, '2026-12-10', estado: 'abierta');
    Cocina::vender($this->local, $lomo, 500, 3000, 1200000, '2026-11-30');

    $menu = app(MenuDelPeriodo::class)->porCategoria($this->local, '2026-12-01', '2026-12-31')[$this->fondos];

    expect($menu->contribucionMediaCent)->toBe(1357)
        ->and($menu->popularidadMinimaMil)->toBe(42000)
        ->and(array_combine(array_column($menu->platos, 'productoId'), array_column($menu->platos, 'cuadrante')))->toBe([
            $lomo => Cuadrante::Estrella, $chaufa => Cuadrante::CaballoDeBatalla, $ceviche => Cuadrante::Rompecabezas,
            $tallarin => Cuadrante::Perro, $nuevo => null,
        ]);
});

it('las consultas no mezclan locales ni empresas', function () {
    $otroLocal = DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Surco', 'direccion' => 'x']);
    Cocina::comprar($otroLocal, $this->pollo, 5000, 1850);
    $plato = Cocina::plato('Lomo', $this->fondos);
    Cocina::vender($otroLocal, $plato, 10, 3000, 1000, '2026-12-10');

    expect(app(StockDelLocal::class)->insumos($this->local)->first()->cantidad_mil)->toBe(0)
        ->and(app(MenuDelPeriodo::class)->porCategoria($this->local, '2026-12-01', '2026-12-31'))->toBe([])
        ->and(Tenancy::ejecutarComo($this->b->id, fn () => app(StockDelLocal::class)->insumos($this->b->localId)->count()))->toBe(0);
});
