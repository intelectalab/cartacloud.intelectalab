<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Comercial\AdministrarPuntos;
use Pos\Application\Comercial\EfectosDeModificadores;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\Modificador;
use Tests\Acceso\Entrada;
use Tests\Clientes\ClientesDePrueba;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;
use Tests\Costeo\Servidor\Cocina;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->cliente = ClientesDePrueba::crear($this->a, $this->ana)['clienteId'];
    $this->platos = Comercial::platos($this->a);
    $this->equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $this->turno = $this->equipo->abrirTurno();
    $this->enA = fn (Closure $accion) => Tenancy::ejecutarComo($this->a->id, $accion);
    $this->filas = fn (string $tabla) => ($this->enA)(fn () => DB::table($tabla)->get()->map(fn (object $fila) => (array) $fila)->all());
    $this->conDescuento = function (int $descuento, array $cambios) {
        $id = (string) Str::uuid();
        $total = 7000 - $descuento;
        $venta = $this->equipo->venta($this->turno, [], ['id' => $id, 'producto_id' => $this->platos['pollo'], 'descuento_cent' => $descuento, 'total_cent' => $total, 'valor_venta_cent' => $total]);
        $venta['totales']['descuento_cent'] = $descuento;
        $venta['totales']['consumo_cent'] = $total;

        return [...$venta, ...array_map(fn (mixed $dato) => $dato instanceof Closure ? $dato($id) : $dato, $cambios)];
    };
    $this->promocion = fn (int $id, int $descuento, ?int $cupon = null) => fn (string $linea) => [
        ['promocion_id' => $id, 'cupon_id' => $cupon, 'nombre' => 'Promo', 'descuento_cent' => $descuento, 'lineas' => [['linea_id' => $linea, 'descuento_cent' => $descuento]]],
    ];
});

it('guarda la promoción con la venta y cuenta el uso del cupón hasta que se anula', function () {
    $id = Comercial::pedir('POST', 'promociones', Comercial::promocion(['requiere_cupon' => true]))->json('id');
    Comercial::pedir('POST', "promociones/$id/cupones", ['codigo' => 'UNO', 'usos_maximos' => 1]);
    $cupon = Comercial::pedir('GET', "promociones/$id/cupones")->json('datos.0.id');
    $venta = ($this->conDescuento)(700, ['promociones' => ($this->promocion)($id, 700, $cupon)]);
    expect($this->equipo->hacer('venta.registrar', $venta)['respuesta'])->toMatchArray(['verificacion' => 'coincide', 'diferencias' => []])
        ->and(($this->filas)('venta_promocion'))->toHaveCount(1)->and(($this->filas)('venta_promocion')[0])->toMatchArray(['cupon_id' => $cupon, 'nombre' => 'Promo', 'descuento_cent' => 700])
        ->and(($this->filas)('cupon')[0]['usos'])->toBe(1)->and(($this->filas)('bandeja_revision'))->toBe([]);

    $otra = ($this->conDescuento)(700, ['promociones' => ($this->promocion)($id, 700, $cupon)]);
    expect($this->equipo->hacer('venta.registrar', $otra)['respuesta']['diferencias'])->toBe(['usos_de_promocion']);
    foreach ([$venta, $otra] as $una) {
        expect($this->equipo->hacer('venta.anular', ['venta_id' => $una['venta_id'], 'turno_id' => $this->turno, 'motivo' => 'x', 'anulado_en' => now('UTC')->toIso8601ZuluString(), 'autorizacion_id' => null])['resultado'])->toBe('aceptada');
    }
    expect(($this->filas)('cupon')[0]['usos'])->toBe(0);
});

it('avisa cuando el descuento no es el de la promoción o falta el cupón', function () {
    $libre = Comercial::pedir('POST', 'promociones', Comercial::promocion())->json('id');
    $conCupon = Comercial::pedir('POST', 'promociones', Comercial::promocion(['requiere_cupon' => true]))->json('id');
    $diferencias = fn (array $cambios, int $descuento) => $this->equipo->hacer('venta.registrar', ($this->conDescuento)($descuento, $cambios))['respuesta']['diferencias'];
    expect($diferencias(['promociones' => ($this->promocion)($libre, 900)], 900))->toBe(['promocion'])
        ->and($diferencias(['promociones' => ($this->promocion)($conCupon, 700)], 700))->toBe(['cupon']);
    $ajena = $this->equipo->hacer('venta.registrar', ($this->conDescuento)(700, ['promociones' => ($this->promocion)(999999999, 700)]));
    expect($ajena['resultado'])->toBe('rechazada')->and($ajena['campos'])->toHaveKey('promociones');
});

it('suma puntos por el consumo, los canjea y los devuelve al anular', function () {
    Comercial::pedir('PATCH', 'programa-puntos', ['activo' => true, 'cent_por_punto' => 1000, 'valor_punto_cent' => 50, 'vence_meses' => null, 'canje' => 'descuento'])->assertOk();
    $saldo = fn () => ($this->enA)(fn () => AdministrarPuntos::saldo($this->cliente));
    $venta = $this->equipo->venta($this->turno, ['cliente_id' => $this->cliente]);
    $venta['totales'] = [...$venta['totales'], 'propina_cent' => 5000];
    $venta['pagos'][] = ['id' => (string) Str::uuid(), 'forma' => 'yape', 'monto_cent' => 5000, 'es_propina' => true];
    expect($this->equipo->hacer('venta.registrar', $venta)['respuesta']['diferencias'])->toBe([])->and($saldo())->toBe(7);

    $canje = fn (int $puntos) => ['cliente_id' => $this->cliente, 'canje' => fn (string $linea) => ['puntos' => $puntos, 'monto_cent' => $puntos * 50, 'tratamiento' => 'descuento', 'lineas' => [['linea_id' => $linea, 'descuento_cent' => $puntos * 50]]]];
    $canjeada = ($this->conDescuento)(200, $canje(4));
    expect($this->equipo->hacer('venta.registrar', $canjeada)['respuesta']['diferencias'])->toBe([])->and($saldo())->toBe(7 - 4 + 6);
    $this->equipo->hacer('venta.anular', ['venta_id' => $canjeada['venta_id'], 'turno_id' => $this->turno, 'motivo' => 'x', 'anulado_en' => now('UTC')->toIso8601ZuluString(), 'autorizacion_id' => null]);
    expect($saldo())->toBe(7)->and($this->equipo->hacer('venta.registrar', ($this->conDescuento)(1000, $canje(20)))['respuesta']['diferencias'])->toBe(['saldo_de_puntos']);
});

it('guarda los platos del combo, descuenta sus insumos y el efecto de las opciones', function () {
    ($this->enA)(function () {
        PersonaActual::fijar($this->ana);
        $this->pollo = Cocina::insumo('Pollo');
        $this->plato = Cocina::plato('Cuarto', $this->platos['categoria'], [new Ingrediente($this->pollo, 250_000, 10_000)]);
        $grupo = GrupoDeModificadores::query()->create(['nombre' => 'Extra', 'minimo' => 0, 'maximo' => 1])->id;
        $this->opcion = Modificador::query()->create(['grupo_id' => $grupo, 'nombre' => 'Más pollo', 'precio_cent' => 500])->id;
        EfectosDeModificadores::guardar($this->opcion, [['insumo_id' => $this->pollo, 'delta_mil' => 50_000]]);
        PersonaActual::olvidar();
    });
    $combo = Comercial::pedir('POST', 'combos', ['nombre' => 'Dúo', 'categoria_id' => $this->platos['categoria'], 'componentes' => [['producto_id' => $this->plato, 'cantidad' => 2]]])->assertCreated();
    $despues = now('UTC')->addMinute()->toIso8601ZuluString();
    $componente = (string) Str::uuid();
    $venta = $this->equipo->venta($this->turno, ['cobrada_en' => $despues], [
        'producto_id' => $combo->json('id'), 'componentes' => [['id' => $componente, 'componente_id' => $combo->json('componentes.0.id'), 'producto_id' => $this->plato, 'nombre' => 'Cuarto', 'cantidad_mil' => 2000, 'recargo_cent' => 0]],
        'modificadores' => [['id' => (string) Str::uuid(), 'modificador_id' => $this->opcion, 'nombre' => 'Más pollo', 'precio_cent' => 500, 'linea_componente_id' => $componente]],
    ]);
    expect($this->equipo->hacer('venta.registrar', $venta)['resultado'])->toBe('aceptada')
        ->and(($this->filas)('venta_detalle_componente')[0])->toMatchArray(['id' => $componente, 'cantidad_mil' => 2000])
        ->and(($this->filas)('venta_detalle_modificador')[0]['linea_componente_id'])->toBe($componente)
        ->and(($this->enA)(fn () => Cocina::saldo($this->pollo)[0]))->toBe(-2 * 2 * 300_000);
});

it('mide las sugerencias y cuenta su importe una sola vez', function () {
    $mostrada = fn (int $porPlato, bool $aceptada) => ['id' => (string) Str::uuid(), 'producto_id' => $porPlato, 'sugerir_producto_id' => $this->platos['pollo'], 'fuente' => 'regla', 'mostrada_en' => now('UTC')->toIso8601ZuluString(), 'aceptada' => $aceptada];
    $venta = $this->equipo->venta($this->turno, ['sugerencias' => [$mostrada($this->platos['papas'], true), $mostrada($this->platos['chicha'], true), $mostrada($this->platos['gaseosa'], false)]], ['producto_id' => $this->platos['pollo']]);
    expect($this->equipo->hacer('venta.registrar', $venta)['respuesta']['diferencias'])->toBe([])->and(array_column(($this->filas)('sugerencia_mostrada'), 'importe_cent'))->toEqualCanonicalizing([7000, 0, 0]);
});

it('entrega lo comercial en la descarga', function () {
    Comercial::pedir('POST', 'promociones', Comercial::promocion());
    $this->equipo->descargar()->assertOk()->assertJsonCount(1, 'entidades.promocion')->assertJsonPath('entidades.programa_puntos', []);
});
