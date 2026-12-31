<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Reportes\AvisosVigentes;
use Pos\Infrastructure\Reportes\ImpactoDelSistema;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;
use Tests\Acceso\Entrada;
use Tests\Costeo\Servidor\Cocina;
use Tests\Permisos\Servidor\Equipo;
use Tests\Personal\Servidor\PersonalDePrueba;
use Tests\Reportes\Cuenta;

conDosEmpresas();

const DEL_DIEZ_AL_ONCE = ['desde' => '2026-12-10', 'hasta' => '2026-12-11'];

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->local = $this->a->localId;
    enA(function () {
        $this->surco = DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Surco', 'direccion' => 'x']);
        $fondos = Cocina::categoria('Fondos');
        $this->brasa = Cocina::plato('Brasa', $fondos);
        $this->chicha = Cocina::plato('Chicha', $fondos);
    });
    $this->supervisor = Entrada::persona($this->a->id, 'Sara', RolDeFabrica::Supervisor, $this->local);
    Entrada::persona($this->a->id, 'Gema', RolDeFabrica::Administrador, $this->surco);
});

afterEach(fn () => PersonaActual::olvidar());

function enA(Closure $accion): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $accion);
}

function reporte(string $cual, array $datos = [], string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->getJson("v1/reportes/$cual?".http_build_query($datos));
}

function ventasDeEjemplo(): void
{
    enA(function () {
        $prueba = test();
        $una = Cuenta::cobrada($prueba->local, '2026-12-10', '2026-12-11 01:10+00', [
            'mozo_id' => $prueba->supervisor, 'recargo_cent' => 221, 'propina_cent' => 500, 'icbper_cent' => 50, 'envio_cent' => 700,
        ]);
        $una->con($prueba->brasa, 'Pollo a la brasa', 2, 4000, 420, 700500);
        $una->con($prueba->chicha, 'Chicha', 1, 905, 95);
        $una->con($prueba->brasa, 'Pollo a la brasa', 1, 2000, 210, 700500, ['anulado_en' => '2026-12-11 01:00+00']);
        $una->pagada('efectivo', 3000)->pagada('yape', 3391)->pagada('yape', 500, esPropina: true);

        $madrugada = Cuenta::cobrada($prueba->local, '2026-12-10', '2026-12-11 07:30+00', ['canal' => 'delivery', 'cajero_id' => $prueba->ana]);
        $madrugada->con($prueba->brasa, 'Brasa', 1, 2000, 210, 700500);
        $madrugada->pagada('tarjeta', 2210);

        Cuenta::cobrada($prueba->surco, '2026-12-11', '2026-12-11 18:00+00')->con($prueba->chicha, 'Chicha', 3, 2715, 285);
    });
}

it('suma la venta neta al céntimo, sin IGV, recargo, propina, bolsas ni envío', function () {
    ventasDeEjemplo();

    reporte('resumen', ['local_id' => $this->local, ...DEL_DIEZ_AL_ONCE])->assertOk()->assertExactJson([
        'venta_neta_cent' => 6905, 'cuentas' => 2, 'anterior' => null, 've_costos' => true, 'costo_insumos_bp' => 3503, 'venta_sin_costo_cent' => 905,
        'meta_insumos_bp' => null, 'costo_laboral_bp' => null, 'meta_laboral_bp' => null, 'cajas_abiertas' => 0,
        'por_hora' => [
            ['hora' => 20, 'venta_neta_cent' => 4905, 'cuentas' => 1],
            ...array_map(fn (int $hora) => ['hora' => $hora, 'venta_neta_cent' => 0, 'cuentas' => 0], [21, 22, 23, 0, 1]),
            ['hora' => 2, 'venta_neta_cent' => 2000, 'cuentas' => 1],
        ],
        'platos' => [['producto_id' => $this->brasa, 'nombre' => 'Pollo a la brasa', 'unidades_mil' => 3000, 'contribucion_cent' => 3898]],
    ]);
});

it('desglosa las ventas por día, canal, persona y plato, y todo suma lo mismo', function () {
    ventasDeEjemplo();
    $ventas = reporte('ventas', DEL_DIEZ_AL_ONCE)->assertOk()->json();

    expect([$ventas['venta_neta_cent'], $ventas['cuentas'], $ventas['ticket_promedio_cent'], $ventas['items_por_cuenta_mil'], $ventas['recargo_cent'], $ventas['anterior']])
        ->toBe([9620, 3, 3207, 2333, 221, null])
        ->and($ventas['por_dia'])->toBe([
            ['dia' => '2026-12-10', 'venta_neta_cent' => 6905, 'cuentas' => 2, 'ticket_promedio_cent' => 3453, 'frente_al_promedio_bp' => 4356],
            ['dia' => '2026-12-11', 'venta_neta_cent' => 2715, 'cuentas' => 1, 'ticket_promedio_cent' => 2715, 'frente_al_promedio_bp' => -4356],
        ])
        ->and(array_column($ventas['por_canal'], 'venta_neta_cent', 'nombre'))->toBe(['Salón' => 7620, 'Delivery propio' => 2000])
        ->and(array_column($ventas['por_persona'], 'venta_neta_cent', 'nombre'))->toBe(['Sara' => 4905, 'Sin persona asignada' => 2715, 'Ana' => 2000])
        ->and(array_map(fn (array $plato) => [$plato['producto_id'], $plato['unidades_mil'], $plato['venta_neta_cent']], $ventas['por_plato']))
        ->toBe([[$this->brasa, 3000, 6000], [$this->chicha, 4000, 3620]]);
    foreach (['por_dia', 'por_hora', 'por_canal', 'por_persona', 'por_plato'] as $parte) {
        expect(array_sum(array_column($ventas[$parte], 'venta_neta_cent')))->toBe(9620);
    }
});

it('hoy es el día operativo hasta la hora de corte, también para toda la empresa', function (string $momento, string $dia) {
    ventasDeEjemplo();
    config(['acceso.horas_de_sesion' => 1_000_000]);
    $this->travelTo($momento);
    $hoy = fn (array $datos) => reporte('ventas', $datos)->assertOk()->json('por_dia.0.dia');

    expect([$hoy([]), $hoy(['local_id' => $this->local]), test()->withToken(Entrada::token('Ana'))->getJson('v1/sesion')->json('locales.0.hora_corte')])->toBe([$dia, $dia, '05:00']);
})->with([
    'a la 1 de la madrugada' => ['2026-12-11 06:00:00', '2026-12-10'],
    'justo antes del corte' => ['2026-12-11 09:59:00', '2026-12-10'],
]);

it('compara con el periodo anterior de igual duración', function () {
    ventasDeEjemplo();

    reporte('ventas', ['desde' => '2026-12-12', 'hasta' => '2026-12-13'])
        ->assertJson(['venta_neta_cent' => 0, 'ticket_promedio_cent' => null, 'por_dia' => [], 'anterior' => ['desde' => '2026-12-10', 'hasta' => '2026-12-11', 'venta_neta_cent' => 9620]]);
    reporte('resumen', ['desde' => '2026-12-12', 'hasta' => '2026-12-13'])->assertJsonPath('anterior', ['desde' => '2026-12-10', 'hasta' => '2026-12-11', 'venta_neta_cent' => 9620]);
    reporte('resumen', DEL_DIEZ_AL_ONCE)->assertJsonPath('anterior', null);
});

it('compara cada día con el promedio de los días con ventas', function () {
    enA(function () {
        Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00')->con($this->brasa, 'Brasa', 1, 3000, 0);
        Cuenta::cobrada($this->local, '2026-12-12', '2026-12-12 20:00+00')->con($this->brasa, 'Brasa', 1, 1000, 0);
    });

    $dias = reporte('ventas', ['desde' => '2026-12-10', 'hasta' => '2026-12-12'])->assertJsonPath('promedio_por_dia_cent', 2000)->json('por_dia');
    expect(array_column($dias, 'frente_al_promedio_bp', 'dia'))->toBe(['2026-12-10' => 5000, '2026-12-11' => -10000, '2026-12-12' => -5000])
        ->and(array_column($dias, 'ticket_promedio_cent'))->toBe([3000, null, 1000]);
});

it('una venta anulada el mismo día no suma, y otro día resta el día en que se anula', function () {
    enA(function () {
        $vender = function (string $anulada) {
            $cuenta = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00');
            $cuenta->con($this->brasa, 'Brasa', 1, 2000, 210, 700500);
            $cuenta->pagada('yape', 2210)->anular($anulada);
        };
        Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00')->con($this->chicha, 'Chicha', 1, 905, 95);
        $vender('2026-12-11 09:59+00');
        $vender('2026-12-11 10:01+00');
    });
    $dias = fn (string $dia) => reporte('ventas', ['desde' => $dia, 'hasta' => $dia])->json();

    expect([$dias('2026-12-10')['venta_neta_cent'], $dias('2026-12-10')['cuentas']])->toBe([2905, 2])
        ->and([$dias('2026-12-11')['venta_neta_cent'], $dias('2026-12-11')['cuentas'], $dias('2026-12-11')['por_hora']])
        ->toBe([-2000, -1, [['hora' => 5, 'venta_neta_cent' => -2000, 'cuentas' => -1]]])
        ->and(reporte('ventas', DEL_DIEZ_AL_ONCE)->json('venta_neta_cent'))->toBe(905)
        ->and(reporte('formas-pago', ['desde' => '2026-12-11', 'hasta' => '2026-12-11'])->json('cobrado_cent'))->toBe(-2210);
});

it('una nota de crédito resta su día y cambiar boleta por factura no altera la venta', function () {
    enA(function () {
        $devuelta = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00', ['recargo_cent' => 200]);
        $devuelta->con($this->brasa, 'Brasa', 1, 2000, 210);
        $boleta = $devuelta->comprobante('03', '2026-12-10 20:00+00', 2000, 210, recargoCent: 200);
        $devuelta->comprobante('07', '2026-12-11 20:00+00', 1000, 105, $boleta, recargoCent: 100);

        $cambiada = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 21:00+00');
        $cambiada->con($this->chicha, 'Chicha', 1, 905, 95);
        $original = $cambiada->comprobante('03', '2026-12-10 21:00+00', 905, 95);
        $cambiada->comprobante('07', '2026-12-10 21:05+00', 905, 95, $original);
        $cambiada->comprobante('01', '2026-12-10 21:06+00', 905, 95);
    });
    $ventas = fn (string $dia) => reporte('ventas', ['desde' => $dia, 'hasta' => $dia])->json();

    expect($ventas('2026-12-10')['venta_neta_cent'])->toBe(2905)
        ->and([$ventas('2026-12-11')['venta_neta_cent'], $ventas('2026-12-11')['recargo_cent'], $ventas('2026-12-11')['por_plato'][0]['nombre']])->toBe([-1000, -100, 'Notas de crédito']);
});

it('un cobro dividido en varios comprobantes suma una sola venta', function () {
    enA(function () {
        $cuenta = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00');
        $cuenta->con($this->brasa, 'Brasa', 1, 2000, 210);
        $cuenta->comprobante('03', '2026-12-10 20:00+00', 1000, 105);
        $parte = $cuenta->comprobante('03', '2026-12-10 20:00+00', 1000, 105);
        $cuenta->comprobante('07', '2026-12-11 20:00+00', 1000, 105, $parte);
        $cuenta->comprobante('01', '2026-12-11 20:05+00', 1000, 105);
    });

    expect(reporte('ventas', ['desde' => '2026-12-10', 'hasta' => '2026-12-10'])->json('venta_neta_cent'))->toBe(2000)
        ->and(reporte('ventas', DEL_DIEZ_AL_ONCE)->json('venta_neta_cent'))->toBe(2000);
});

it('un comprobante rechazado y vuelto a emitir no duplica la venta', function () {
    enA(function () {
        $cuenta = Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00');
        $cuenta->con($this->brasa, 'Brasa', 1, 2000, 210);
        $rechazado = $cuenta->comprobante('03', '2026-12-10 20:00+00', 2000, 210);
        DB::table('comprobante')->where('id', $rechazado)->update(['estado' => 'rechazado']);
        $cuenta->comprobante('03', '2026-12-10 20:10+00', 2000, 210);
    });

    expect(reporte('ventas', DEL_DIEZ_AL_ONCE)->json('venta_neta_cent'))->toBe(2000);
});

it('separa la cortesía de lo cobrado', function () {
    ventasDeEjemplo();
    enA(fn () => Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00')->pagada('cortesia', 900));

    reporte('formas-pago', DEL_DIEZ_AL_ONCE)->assertExactJson(['cobrado_cent' => 9101, 'propina_cent' => 500, 'cortesia_cent' => 900, 'datos' => [
        ['forma' => 'yape', 'nombre' => 'Yape', 'importe_cent' => 3891],
        ['forma' => 'efectivo', 'nombre' => 'Efectivo', 'importe_cent' => 3000],
        ['forma' => 'tarjeta', 'nombre' => 'Tarjeta', 'importe_cent' => 2210],
    ]]);
});

it('sin ventas no inventa promedios', function () {
    reporte('ventas', DEL_DIEZ_AL_ONCE)->assertJson(['venta_neta_cent' => 0, 'ticket_promedio_cent' => null, 'items_por_cuenta_mil' => null, 'por_dia' => [], 'por_plato' => []]);
    reporte('resumen', DEL_DIEZ_AL_ONCE)->assertJson(['costo_insumos_bp' => null, 'platos' => []]);
    reporte('impacto')->assertJson(['estado' => 'sin_ventas', 'indicadores' => [['clave' => 'toma_de_pedido', 'base' => null, 'ahora' => null]]]);
});

it('compara la tasa de anulación de cada mozo y cajero con la del local', function () {
    enA(function () {
        $mozo = Equipo::persona('Leo', RolDeFabrica::Mozo, $this->local);
        $de = fn (int $quien) => Cuenta::cobrada($this->local, '2026-12-10', '2026-12-10 20:00+00', ['mozo_id' => $quien, 'cajero_id' => $this->ana]);
        $enviado = ['enviado_cocina_en' => '2026-12-10 19:00+00'];
        [$una, $otra] = [$de($mozo), $de($this->supervisor)];
        [$mala, $lenta, $borrada] = [$una->con($this->brasa, 'x', 1, 2000, 210, 0, $enviado), $una->con($this->brasa, 'x', 1, 2000, 210, 0, $enviado), $una->con($this->chicha, 'x', 1, 905, 95)];
        $una->con($this->chicha, 'x', 1, 905, 95, 0, $enviado);
        foreach (range(1, 4) as $_) {
            $otra->con($this->chicha, 'x', 1, 905, 95, 0, $enviado);
        }
        Cuenta::anularItem($this->local, $mala, $this->ana, 'error_comanda');
        Cuenta::anularItem($this->local, $lenta, $this->ana, 'demora');
        Cuenta::anularItem($this->local, $borrada, $mozo, null);
    });
    $pedido = ['local_id' => $this->local, ...DEL_DIEZ_AL_ONCE];
    $personas = reporte('anulaciones', $pedido)->assertJson(['aviso' => 'Una desviación es una pregunta, no una acusación.', 'tasa_local_bp' => 3750])->json('personas');

    expect(array_map(fn (array $una) => [$una['nombre'], $una['rol'], $una['pedidos'], $una['antes_de_enviar_bp'], $una['despues_de_enviar_bp'], $una['desviacion_bp']], $personas))->toBe([
        ['Ana', 'Cajero', 8, 1250, 2500, 0], ['Leo', 'Mozo', 4, 2500, 5000, 3750], ['Sara', 'Mozo', 4, 0, 0, -3750],
    ]);
    reporte('causas-anulacion', $pedido)->assertJson([
        'pedidos' => 8, 'antes_de_enviar' => 1, 'despues_de_enviar' => 2, 'errores_de_comanda' => 1, 'errores_de_comanda_bp' => 1429, 'cuentas_anuladas' => 0, 'merma_de_servicio_cent' => 0,
        'causas' => [['causa' => 'cliente_cambio', 'antes_de_enviar' => 1], ['causa' => 'demora', 'despues_de_enviar' => 1], ['causa' => 'error_comanda', 'despues_de_enviar' => 1]],
    ]);
});

it('pone los locales uno al lado del otro', function () {
    ventasDeEjemplo();
    $red = reporte('red', DEL_DIEZ_AL_ONCE)->assertOk()->json();

    expect($red['venta_neta_cent'])->toBe(9620)->and($red['locales'])->toBe([
        ['local_id' => $this->local, 'nombre' => 'Centro', 'venta_neta_cent' => 6905, 'cuentas' => 2, 'ticket_promedio_cent' => 3453, 'costo_insumos_bp' => 3503, 'meta_insumos_bp' => null, 'auditoria_bp' => null, 'costo_laboral_bp' => null],
        ['local_id' => $this->surco, 'nombre' => 'Surco', 'venta_neta_cent' => 2715, 'cuentas' => 1, 'ticket_promedio_cent' => 2715, 'costo_insumos_bp' => null, 'meta_insumos_bp' => null, 'auditoria_bp' => null, 'costo_laboral_bp' => null],
    ]);
});

it('compara los primeros 30 días con los últimos', function () {
    enA(function () {
        $medir = function (string $dia, int $minutos, int $items, int $mermaCent, ?string $causa) {
            $cuenta = Cuenta::cobrada($this->local, $dia, "$dia 20:00+00", ['abierta_en' => "$dia 19:00+00"]);
            $enviado = ['enviado_cocina_en' => "$dia 19:10+00"];
            $cuenta->con($this->brasa, 'Brasa', $items, 2000 * $items, 210 * $items, 700000, $enviado);
            if ($causa !== null) {
                Cuenta::anularItem($this->local, $cuenta->con($this->chicha, 'x', 1, 905, 95, 0, [...$enviado, 'anulado_en' => "$dia 19:30+00"]), $this->ana, $causa);
            }
            $area = DB::table('area_preparacion')->value('id') ?? DB::table('area_preparacion')->insertGetId(['tenant_id' => $this->a->id, 'local_id' => $this->local, 'nombre' => 'Cocina']);
            foreach ([$minutos, $minutos + 20] as $minuto) {
                Cuenta::guardar('comanda', ['id' => (string) Str::uuid(), 'local_id' => $this->local, 'venta_id' => $cuenta->id, 'area_preparacion_id' => $area, 'tanda' => 1, 'enviada_en' => "$dia 19:$minuto+00"]);
            }
            Cuenta::guardar('merma', ['local_id' => $this->local, 'clase' => 'almacen', 'insumo_id' => null, 'cantidad_mil' => 1, 'costo_cent' => $mermaCent, 'causa' => 'dano', 'ocurrido_en' => "$dia 20:00+00"]);
        };
        $medir('2026-10-01', 12, 1, 70, 'error_comanda');
        $medir('2026-10-30', 20, 2, 70, null);
        $medir('2026-11-05', 39, 9, 700, null);
        $medir('2026-12-10', 10, 4, 28, null);
    });
    $medida = fn (string $ahora) => enA(fn () => ImpactoDelSistema::medir($this->local, now()->parse($ahora)));
    $despues = $medida('2026-12-20 12:00-05:00');

    expect([$despues['estado'], array_map(fn (array $uno) => array_values($uno), $despues['indicadores'])])->toBe(['comparable', [
        ['toma_de_pedido', 960, 600], ['errores_de_comanda', 3333, 0], ['items_por_cuenta', 1500, 4000], ['cierre_de_caja', null, null], ['merma_de_almacen', 667, 100],
    ]])->and(array_intersect_key($medida('2026-10-15 12:00-05:00'), ['estado' => 1, 'dias_medidos' => 1]))->toBe(['estado' => 'midiendo', 'dias_medidos' => 15])
        ->and($medida('2026-10-15 12:00-05:00')['indicadores'][0]['ahora'])->toBeNull();
});

it('avisa del stock negativo o bajo y de la caja que quedó abierta', function () {
    PersonaActual::fijar($this->ana);
    enA(function () {
        $almacen = DB::table('almacen')->where('local_id', $this->local)->value('id') ?? DB::table('almacen')->insertGetId(['tenant_id' => $this->a->id, 'local_id' => $this->local]);
        foreach (['Pollo' => -5, 'Arroz' => 10, 'Sal' => 900] as $nombre => $cantidad) {
            Cuenta::guardar('insumo_stock', ['almacen_id' => $almacen, 'insumo_id' => Cocina::insumo($nombre, minimoMil: 500), 'cantidad_mil' => $cantidad]);
        }
        Cuenta::guardar('turno_caja', ['id' => (string) Str::uuid(), 'local_id' => $this->local, 'caja_id' => $this->a->cajaId, 'dispositivo_id' => Cuenta::dispositivo($this->local),
            'dia_operativo' => '2026-12-10', 'abierto_por' => $this->ana, 'abierto_en' => '2026-12-10 15:00+00', 'fondo_cent' => 0]);
    });
    $avisos = fn (string $quien) => test()->withToken(Entrada::token($quien))->getJson('v1/avisos')->assertOk()->json('datos');
    $comun = ['local_id' => $this->local, 'local' => 'Centro', 'cantidad' => 1];

    expect($avisos('Sara'))->toBe([
        ['tipo' => 'caja_sin_cerrar', ...$comun, 'nombres' => ['Caja 1']],
        ['tipo' => 'stock_negativo', ...$comun, 'nombres' => ['Pollo']],
        ['tipo' => 'stock_bajo', ...$comun, 'nombres' => ['Arroz']],
    ])->and($avisos('Gema'))->toBe([])->and(array_column($avisos('Ana'), 'tipo'))->toBe(['caja_sin_cerrar', 'stock_negativo', 'stock_bajo']);
});

it('avisa del costo laboral sobre la meta solo a quien ve costos', function () {
    config(['acceso.horas_de_sesion' => 1_000_000]);
    $this->travelTo('2026-12-12 15:00:00');
    ventasDeEjemplo();
    PersonalDePrueba::jornada($this->a, $this->supervisor, '2026-12-10 10:00', '2026-12-10 11:00');
    PersonalDePrueba::costo($this->a, $this->supervisor, 1200, '2026-12-01');
    $avisos = fn (string $quien) => collect(test()->withToken(Entrada::token($quien))->getJson('v1/avisos')->assertOk()->json('datos'))->where('tipo', 'costo_laboral_alto')->values()->all();
    $meta = fn (?int $bp) => enA(fn () => DB::table('local')->where('id', $this->local)->update(['meta_laboral_bp' => $bp]));

    $meta(1000);
    expect($avisos('Ana'))->toHaveCount(1)->and($avisos('Ana')[0])->toMatchArray(['local' => 'Centro', 'datos' => ['valor_bp' => 1738, 'referencia_bp' => 1000, 'desde' => '2026-12-05', 'hasta' => '2026-12-11']])
        ->and($avisos('Sara'))->toBe([]);
    $meta(1738);
    expect($avisos('Ana'))->toBe([]);
    $meta(null);
    expect($avisos('Ana'))->toBe([]);
});

it('avisa del plato que menos margen deja frente al promedio de la carta', function () {
    PersonaActual::fijar($this->ana);
    enA(function () {
        DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'general', 'vigente_desde' => '2026-01-01']);
        $pollo = Cocina::insumo('Pollo');
        Cocina::comprar($this->local, $pollo, 10000, 1000);
        $fondos = Cocina::categoria('Otros');
        $caro = Cocina::plato('Mostrito', $fondos, [new Ingrediente($pollo, 1500000, 10000)]);
        $bueno = Cocina::plato('Ensalada', $fondos, [new Ingrediente($pollo, 100000, 10000)]);
        Cocina::lista([$caro => 2360, $bueno => 2360]);
    });
    $avisos = fn (string $quien) => collect(test()->withToken(Entrada::token($quien))->getJson('v1/avisos')->assertOk()->json('datos'))->where('tipo', 'margen_bajo')->where('local', 'Centro')->values()->all();

    expect($avisos('Ana'))->toHaveCount(1)->and($avisos('Ana')[0]['nombres'])->toBe(['Mostrito'])
        ->and($avisos('Ana')[0]['datos'])->toMatchArray(['valor_bp' => 2500, 'referencia_bp' => 6000])->and($avisos('Sara'))->toBe([]);
});

it('avisa del cambio de tasa con la fecha y la tasa guardadas', function () {
    config(['acceso.horas_de_sesion' => 1_000_000]);
    enA(fn () => DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01']));
    $avisos = function (string $ahora, string $quien = 'Ana') {
        $this->travelTo($ahora);

        return collect(test()->withToken(Entrada::token($quien))->getJson('v1/avisos')->assertOk()->json('datos'))->where('tipo', 'cambio_de_tasa')->values()->all();
    };
    $tasa = fn (string $dia) => enA(fn () => DB::table('tasa_impuesto')->where('regimen', 'restaurante_mype')->where('vigente_desde', $dia)->value('tasa_bp'));

    expect($avisos('2026-11-30 15:00:00'))->toBe([])->and($avisos('2026-12-10 15:00:00', 'Sara'))->toBe([]);
    $aviso = $avisos('2026-12-10 15:00:00');
    expect($aviso)->toHaveCount(1)->and($aviso[0]['local_id'])->toBeNull()->and($aviso[0]['datos'])->toBe([
        'fecha' => '2027-01-01', 'regimen' => 'restaurante_mype', 'tasa_antes_bp' => $tasa('2026-01-01'), 'tasa_despues_bp' => $tasa('2027-01-01'), 'confirmada' => false,
    ])->and($avisos('2027-01-02 15:00:00'))->toBe([]);

    enA(fn () => DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'general', 'vigente_desde' => '2027-02-01']));
    expect($avisos('2027-01-10 15:00:00')[0]['datos'])->toMatchArray(['fecha' => '2027-02-01', 'regimen' => 'general', 'tasa_antes_bp' => $tasa('2027-01-01')]);
});

it('la caja del mismo día operativo todavía no avisa', function () {
    enA(fn () => Cuenta::guardar('turno_caja', ['id' => (string) Str::uuid(), 'local_id' => $this->local, 'caja_id' => $this->a->cajaId, 'dispositivo_id' => Cuenta::dispositivo($this->local),
        'dia_operativo' => '2026-12-10', 'abierto_por' => $this->ana, 'abierto_en' => '2026-12-10 15:00+00', 'fondo_cent' => 0]));
    $avisos = fn (string $ahora) => enA(fn () => AvisosVigentes::para(app(AsignacionesGuardadas::class)->permisosDe($this->ana), now()->parse($ahora)));

    expect([count($avisos('2026-12-11 04:59-05:00')), count($avisos('2026-12-11 05:00-05:00'))])->toBe([0, 1]);
});

it('cada persona ve solo lo de su local y solo quien tiene el permiso ve costos', function () {
    ventasDeEjemplo();
    $enCentro = ['local_id' => $this->local, ...DEL_DIEZ_AL_ONCE];
    $enSurco = ['local_id' => $this->surco, ...DEL_DIEZ_AL_ONCE];
    foreach (['resumen', 'ventas', 'formas-pago', 'causas-anulacion', 'impacto'] as $cual) {
        reporte($cual, $enCentro, 'Sara')->assertOk();
        reporte($cual, $enSurco, 'Sara')->assertForbidden();
        reporte($cual, DEL_DIEZ_AL_ONCE, 'Sara')->assertForbidden();
        reporte($cual, $enSurco, 'Gema')->assertOk();
        reporte($cual, ['local_id' => $this->b->localId], 'Ana')->assertUnprocessable();
    }
    reporte('resumen', $enCentro, 'Sara')->assertJson(['ve_costos' => false, 'costo_insumos_bp' => null, 'venta_sin_costo_cent' => null, 'platos' => null]);
    reporte('causas-anulacion', $enCentro, 'Sara')->assertJson(['ve_costos' => false, 'merma_de_servicio_cent' => null]);
    reporte('anulaciones', $enCentro, 'Sara')->assertForbidden();
    reporte('anulaciones', $enSurco, 'Gema')->assertOk();
    reporte('anulaciones', $enCentro, 'Gema')->assertForbidden();
    reporte('anulaciones', DEL_DIEZ_AL_ONCE)->assertUnprocessable();
    reporte('red', DEL_DIEZ_AL_ONCE, 'Gema')->assertForbidden();
});

it('no mezcla empresas', function () {
    ventasDeEjemplo();

    expect(Tenancy::ejecutarComo($this->b->id, fn () => VentasDelPeriodo::de(new Periodo(null, '2026-12-01', '2026-12-31'))->total()->vacio()))->toBeTrue();
});

it('rechaza fechas que no sirven', function (array $fechas) {
    reporte('ventas', $fechas)->assertUnprocessable()->assertJsonStructure(['campos']);
})->with([
    'al revés' => [['desde' => '2026-12-11', 'hasta' => '2026-12-10']],
    'incompletas' => [['desde' => '2026-12-11']],
    'más de un año' => [['desde' => '2025-01-01', 'hasta' => '2026-12-10']],
    'no es fecha' => [['desde' => 'ayer', 'hasta' => 'hoy']],
]);

it('muestra el costo laboral y la auditoría solo cuando están completos', function () {
    ventasDeEjemplo();
    PersonalDePrueba::jornada($this->a, $this->supervisor, '2026-12-10 10:00', '2026-12-10 11:00');
    $laboral = fn () => [reporte('resumen', ['local_id' => $this->local, ...DEL_DIEZ_AL_ONCE])->json('costo_laboral_bp'), reporte('red', DEL_DIEZ_AL_ONCE)->json('locales.0.costo_laboral_bp')];
    $sinCosto = $laboral();
    PersonalDePrueba::costo($this->a, $this->supervisor, 1200, '2026-12-01');
    enA(function () {
        foreach (['auditoria' => [9000, 8001], 'cierre' => [1000]] as $momento => $puntajes) {
            $plantilla = DB::table('checklist_plantilla')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => $momento, 'momento' => $momento]);
            foreach ($puntajes as $puntaje) {
                Cuenta::guardar('checklist_ejecucion', ['id' => (string) Str::uuid(), 'local_id' => $this->local, 'plantilla_id' => $plantilla, 'usuario_id' => $this->ana,
                    'iniciado_en' => '2026-12-10 20:00+00', 'firmado_en' => '2026-12-10 21:00+00', 'firmado_por' => $this->ana, 'puntaje_bp' => $puntaje]);
            }
        }
    });

    expect($sinCosto)->toBe([null, null])->and($laboral())->toBe([1738, 1738])
        ->and(reporte('red', DEL_DIEZ_AL_ONCE)->json('locales.*.auditoria_bp'))->toBe([8501, null]);
});
