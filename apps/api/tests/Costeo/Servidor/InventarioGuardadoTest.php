<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Pos\Application\Costeo\AdministrarInsumos;
use Pos\Application\Costeo\AdministrarRecetas;
use Pos\Application\Costeo\CompraRecibida;
use Pos\Application\Costeo\ContarInventario;
use Pos\Application\Costeo\DatosDeInsumo;
use Pos\Application\Costeo\LineaComprada;
use Pos\Application\Costeo\RegistrarCompra;
use Pos\Application\Costeo\RegistrarMerma;
use Pos\Application\Costeo\RegistrarProduccion;
use Pos\Domain\Costeo\CausaDeMerma;
use Pos\Domain\Costeo\ComprobanteDeCompra;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\ModoDeDescarga;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Costeo\Servidor\Cocina;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->local = $this->a->localId;
    $this->dueno = Equipo::persona('luis', RolDeFabrica::Dueno);
    $this->mozo = Equipo::persona('ana', RolDeFabrica::Mozo);
    PersonaActual::fijar($this->dueno);
    $this->pollo = Cocina::insumo('Pollo');
    $this->conteo = app(ContarInventario::class);
});
afterEach(fn () => PersonaActual::olvidar());

function ultimaLineaDeCompra(): object
{
    return DB::table('recepcion_linea')->orderByDesc('id')->first();
}

it('una compra suma stock y promedia el costo', function () {
    Cocina::comprar($this->local, $this->pollo, 5000, 1850);
    $primera = Cocina::saldo($this->pollo);
    $compra = Cocina::comprar($this->local, $this->pollo, 10000, 2000);

    expect($primera)->toBe([5000000, 1850])
        ->and(Cocina::saldo($this->pollo))->toBe([15000000, 1950])
        ->and(DB::table('recepcion')->where('id', $compra->recepcionId)->value('total_cent'))->toBe(20000)
        ->and(DB::table('movimiento_inventario')->where('insumo_id', $this->pollo)->orderBy('creado_en')->pluck('cantidad_mil')->all())->toBe([5000000, 10000000]);
});

it('guarda el costo sin IGV cuando la compra da crédito fiscal', function () {
    Cocina::comprar($this->local, $this->pollo, 1000, 11800, 1800, ComprobanteDeCompra::Factura);
    $conFactura = ultimaLineaDeCompra();
    $otro = Cocina::insumo('Aceite');
    Cocina::comprar($this->local, $otro, 1000, 11800, 1800, ComprobanteDeCompra::Boleta);
    $conBoleta = ultimaLineaDeCompra();

    expect([$conFactura->costo_unit_compra_cent, $conFactura->da_credito_fiscal])->toBe([10000, true])
        ->and([$conBoleta->costo_unit_compra_cent, $conBoleta->da_credito_fiscal])->toBe([11800, false])
        ->and(Cocina::saldo($otro))->toBe([1000000, 11800]);
});

it('avisa cuando el precio sube más que el umbral contra la compra anterior', function () {
    $sinAnterior = Cocina::comprar($this->local, $this->pollo, 1000, 1850);
    $justoEnElUmbral = Cocina::comprar($this->local, $this->pollo, 1000, 2035);
    $sube = Cocina::comprar($this->local, $this->pollo, 1000, 2300);

    expect($sinAnterior->alertas)->toBe([])
        ->and($justoEnElUmbral->alertas)->toBe([])
        ->and([$sube->alertas[0]->insumoId, $sube->alertas[0]->variacionBp, $sube->alertas[0]->costoAnteriorMc, $sube->alertas[0]->costoNuevoMc])
        ->toBe([$this->pollo, 1302, 2035, 2300])
        ->and(ultimaLineaDeCompra()->variacion_precio_bp)->toBe(1302);
});

it('compara el precio con la compra anterior del mismo local', function () {
    $otroLocal = DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Surco', 'direccion' => 'x']);
    Cocina::comprar($this->local, $this->pollo, 1000, 1850);
    $primeraDelOtro = Cocina::comprar($otroLocal, $this->pollo, 1000, 2100);
    $compra = Cocina::comprar($this->local, $this->pollo, 1000, 2100);

    expect($primeraDelOtro->alertas)->toBe([])
        ->and(array_column($compra->alertas, 'variacionBp'))->toBe([1351]);
});

it('dos líneas del mismo insumo se comparan con la compra anterior y suman ambas', function () {
    Cocina::comprar($this->local, $this->pollo, 1000, 1850);
    $compra = app(RegistrarCompra::class)->recibir(new CompraRecibida($this->local, Cocina::proveedor(), ComprobanteDeCompra::Boleta, null, [
        new LineaComprada($this->pollo, 1000, 2300, 0), new LineaComprada($this->pollo, 1000, 2300, 0),
    ]));

    expect(array_column($compra->alertas, 'costoAnteriorMc'))->toBe([1850, 1850])
        ->and(Cocina::saldo($this->pollo)[0])->toBe(3000000);
});

it('la compra es todo o nada', function () {
    $compra = new CompraRecibida($this->local, Cocina::proveedor(), ComprobanteDeCompra::Boleta, null, [
        new LineaComprada($this->pollo, 1000, 1850, 0), new LineaComprada($this->pollo, 0, 1850, 0),
    ]);

    expect(Equipo::como($this->dueno, fn () => app(RegistrarCompra::class)->recibir($compra)))->toBe('datos_invalidos')
        ->and(Cocina::saldo($this->pollo))->toBe([0, 0])
        ->and(DB::table('recepcion')->count())->toBe(0);
});

it('la merma descuenta stock, guarda su costo y exige detalle en otro', function () {
    Cocina::comprar($this->local, $this->pollo, 5000, 1950);
    $merma = app(RegistrarMerma::class);
    $id = $merma->deAlmacen($this->local, $this->pollo, 500000, CausaDeMerma::Vencimiento);
    $sinDetalle = Equipo::como($this->dueno, fn () => $merma->deAlmacen($this->local, $this->pollo, 1000, CausaDeMerma::Otro, ' '));

    expect(Cocina::saldo($this->pollo))->toBe([4500000, 1950])
        ->and(DB::table('merma')->where('id', $id)->value('costo_cent'))->toBe(975)
        ->and($sinDetalle)->toBe('datos_invalidos');
});

it('producir una preparación consume ingredientes y le da costo', function () {
    $tomate = Cocina::insumo('Tomate');
    $ajo = Cocina::insumo('Ajo');
    $salsa = Cocina::insumo('Salsa', esPreparacion: true);
    app(AdministrarRecetas::class)->guardarDePreparacion($salsa, [new Ingrediente($tomate, 2000000, 8000), new Ingrediente($ajo, 100000, 10000)], 1500000);
    Cocina::comprar($this->local, $tomate, 10000, 350);
    Cocina::comprar($this->local, $ajo, 1000, 1500);

    app(RegistrarProduccion::class)->producir($this->local, $salsa, 2000, 2800000);

    expect(Cocina::saldo($tomate))->toBe([5000000, 350])
        ->and(Cocina::saldo($ajo))->toBe([800000, 1500])
        ->and(Cocina::saldo($salsa))->toBe([2800000, 732]);
});

it('el conteo oculta el teórico hasta declarar y ajusta con causa', function () {
    Cocina::comprar($this->local, $this->pollo, 5200, 1950);
    $id = $this->conteo->abrir($this->local);
    $this->conteo->anotar($id, [$this->pollo => 4950000]);
    $antes = $this->conteo->ver($id);
    $sinDeclarar = Equipo::como($this->dueno, fn () => $this->conteo->cerrar($id, []));
    PersonaActual::fijar($this->dueno);
    $this->conteo->declarar($id);
    $despues = $this->conteo->ver($id);
    $cambiar = Equipo::como($this->dueno, fn () => $this->conteo->anotar($id, [$this->pollo => 5200000]));
    $sinCausa = Equipo::como($this->dueno, fn () => $this->conteo->cerrar($id, []));
    $saldoSinCausa = Cocina::saldo($this->pollo);
    $cerrar = Equipo::como($this->dueno, fn () => $this->conteo->cerrar($id, [$this->pollo => 'Derrame']));

    expect([$antes[0]->contadoMil, $antes[0]->diferencia])->toBe([4950000, null])
        ->and([$despues[0]->diferencia->cantidadMil, $despues[0]->diferencia->valorCent])->toBe([-250000, -488])
        ->and([$sinDeclarar, $cambiar, $sinCausa, $cerrar])->toBe(['conteo_sin_declarar', 'conteo_declarado', 'datos_invalidos', 'hecho'])
        ->and($saldoSinCausa)->toBe([5200000, 1950])
        ->and(Cocina::saldo($this->pollo))->toBe([4950000, 1950])
        ->and(DB::table('inventario_fisico_linea')->where('inventario_id', $id)->value('causa_diferencia'))->toBe('Derrame');
});

it('no abre dos conteos a la vez ni declara uno vacío', function () {
    $id = $this->conteo->abrir($this->local);

    expect(Equipo::como($this->dueno, fn () => $this->conteo->abrir($this->local)))->toBe('conteo_en_curso')
        ->and(Equipo::como($this->dueno, fn () => $this->conteo->declarar($id)))->toBe('datos_invalidos');
});

it('el saldo siempre es la suma de los movimientos', function () {
    Cocina::comprar($this->local, $this->pollo, 5000, 1850);
    app(RegistrarMerma::class)->deAlmacen($this->local, $this->pollo, 7000000, CausaDeMerma::Dano);
    $negativo = Cocina::saldo($this->pollo);
    Cocina::comprar($this->local, $this->pollo, 3000, 2000);

    expect($negativo)->toBe([-2000000, 1850])
        ->and(Cocina::saldo($this->pollo))->toBe([1000000, 2000])
        ->and((int) DB::table('movimiento_inventario')->where('insumo_id', $this->pollo)->sum('cantidad_mil'))->toBe(1000000);
});

it('cada cambio de receta crea una versión y conserva la anterior', function () {
    $recetas = app(AdministrarRecetas::class);
    $plato = Cocina::plato('Pollo a la brasa', Cocina::categoria('Fondos'));
    $primera = $recetas->guardarDePlato($plato, [new Ingrediente($this->pollo, 200000, 7700)]);
    $segunda = $recetas->guardarDePlato($plato, [new Ingrediente($this->pollo, 250000, 7700)]);

    expect(DB::table('receta_version')->whereIn('id', [$primera, $segunda])->orderBy('id')->pluck('numero')->all())->toBe([1, 2])
        ->and(DB::table('receta_linea')->where('receta_version_id', $primera)->value('cantidad_neta_mil'))->toBe(200000)
        ->and(DB::table('receta')->where('producto_id', $plato)->count())->toBe(1);
});

it('rechaza recetas que la especificación no permite', function (Closure $guardar, string $esperado) {
    $this->salsa = Cocina::insumo('Salsa', esPreparacion: true);
    $this->otraSalsa = Cocina::insumo('Otra salsa', esPreparacion: true);
    $this->plato = Cocina::plato('Pollo', Cocina::categoria('Fondos'));
    $this->recetas = app(AdministrarRecetas::class);

    expect(Equipo::como($this->dueno, fn () => $guardar->call($this)))->toBe($esperado)
        ->and(DB::table('receta_version')->count())->toBe(0);
})->with([
    'preparación dentro de otra' => [fn () => $this->recetas->guardarDePreparacion($this->salsa, [new Ingrediente($this->otraSalsa, 1000, 10000)], 1000), 'datos_invalidos'],
    'preparación dentro de sí misma' => [fn () => $this->recetas->guardarDePreparacion($this->salsa, [new Ingrediente($this->salsa, 1000, 10000)], 1000), 'datos_invalidos'],
    'receta de un insumo que no es preparación' => [fn () => $this->recetas->guardarDePreparacion($this->pollo, [new Ingrediente($this->pollo, 1000, 10000)], 1000), 'no_es_preparacion'],
    'sin ingredientes' => [fn () => $this->recetas->guardarDePlato($this->plato, []), 'datos_invalidos'],
    'rendimiento imposible' => [fn () => $this->recetas->guardarDePlato($this->plato, [new Ingrediente($this->pollo, 1000, 0)]), 'datos_invalidos'],
    'insumo que no existe' => [fn () => $this->recetas->guardarDePlato($this->plato, [new Ingrediente(999999999, 1000, 10000)]), 'relacion_invalida'],
]);

it('la unidad no cambia cuando el insumo ya tiene movimientos', function () {
    $insumos = app(AdministrarInsumos::class);
    $datos = fn (string $nombre, int $factor) => new DatosDeInsumo($nombre, 'kg', 'g', $factor, ModoDeDescarga::PorConteo, false, 1000);
    $insumos->editar($this->pollo, $datos('Pollo entero', 500));
    Cocina::comprar($this->local, $this->pollo, 1000, 1850);

    expect(Equipo::como($this->dueno, fn () => $insumos->editar($this->pollo, $datos('Pollo', 1000))))->toBe('unidad_en_uso')
        ->and(Equipo::como($this->dueno, fn () => $insumos->editar($this->pollo, $datos('Pollo fresco', 500))))->toBe('hecho')
        ->and(DB::table('insumo')->where('id', $this->pollo)->value('nombre'))->toBe('Pollo fresco');
});

it('una preparación con receta no deja de ser preparación', function () {
    $salsa = Cocina::insumo('Salsa', esPreparacion: true);
    app(AdministrarRecetas::class)->guardarDePreparacion($salsa, [new Ingrediente($this->pollo, 1000, 10000)], 1000);
    $datos = new DatosDeInsumo('Salsa', 'kg', 'g', 1000, ModoDeDescarga::PorReceta, false);

    expect(Equipo::como($this->dueno, fn () => app(AdministrarInsumos::class)->editar($salsa, $datos)))->toBe('unidad_en_uso');
});

it('no archiva un insumo que está en una receta vigente', function () {
    Cocina::plato('Pollo', Cocina::categoria('Fondos'), [new Ingrediente($this->pollo, 1000, 10000)]);
    $sal = Cocina::insumo('Sal');
    $insumos = app(AdministrarInsumos::class);

    expect(Equipo::como($this->dueno, fn () => $insumos->archivar($this->pollo, 'ya no se usa')))->toBe('insumo_en_uso')
        ->and(Equipo::como($this->dueno, fn () => $insumos->archivar($sal, 'ya no se usa')))->toBe('hecho')
        ->and(Equipo::como($this->dueno, fn () => Cocina::comprar($this->local, $sal, 1000, 100)))->toBe('relacion_invalida');
});

it('exige permiso en cada operación', function (Closure $operacion) {
    expect(Equipo::como($this->mozo, fn () => $operacion->call($this)))->toBe('sin_capacidad');
})->with([
    'insumo' => [fn () => Cocina::insumo('Sal')],
    'receta' => [fn () => app(AdministrarRecetas::class)->guardarDePlato(1, [])],
    'compra' => [fn () => app(RegistrarCompra::class)->recibir(new CompraRecibida($this->local, 1, ComprobanteDeCompra::Boleta, null, []))],
    'merma' => [fn () => app(RegistrarMerma::class)->deAlmacen($this->local, $this->pollo, 1, CausaDeMerma::Robo)],
    'producción' => [fn () => app(RegistrarProduccion::class)->producir($this->local, $this->pollo, 1000, 1000)],
    'conteo' => [fn () => $this->conteo->abrir($this->local)],
]);

it('no alcanza insumos, locales ni conteos de otra empresa', function () {
    $ajeno = Tenancy::ejecutarComo($this->b->id, fn () => DB::table('insumo')->insertGetId([
        'tenant_id' => $this->b->id, 'nombre' => 'Ajeno', 'unidad_compra' => 'kg', 'unidad_consumo' => 'g', 'factor_conversion' => 1000,
    ]));

    expect(Equipo::como($this->dueno, fn () => Cocina::comprar($this->local, $ajeno, 1000, 100)))->toBe('relacion_invalida')
        ->and(fn () => Equipo::como($this->dueno, fn () => $this->conteo->abrir($this->b->localId)))->toThrow(ModelNotFoundException::class)
        ->and(fn () => Equipo::como($this->dueno, fn () => app(AdministrarInsumos::class)->archivar($ajeno, 'x')))->toThrow(ModelNotFoundException::class);
});

it('deja cada operación en la bitácora', function () {
    Cocina::comprar($this->local, $this->pollo, 1000, 1850);
    app(RegistrarMerma::class)->deAlmacen($this->local, $this->pollo, 1000, CausaDeMerma::Robo);

    expect(DB::table('auditoria')->where('usuario_id', $this->dueno)->orderBy('id')->pluck('accion')->all())
        ->toBe(['insumo.crear', 'compra.recibir', 'merma.registrar']);
});
