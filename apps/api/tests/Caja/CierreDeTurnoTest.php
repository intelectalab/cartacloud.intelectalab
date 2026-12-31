<?php

use Pos\Domain\Caja\Arqueo;
use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\CierreDeTurno;
use Pos\Domain\Caja\CuentaPorCobrar;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Caja\ImpedimentoDeCierre;
use Pos\Domain\Caja\RevisionDeCierre;

function arqueoCon(int $diferencia): Arqueo
{
    return Arqueo::comparar(
        ['efectivo' => 10000],
        ['efectivo' => 10000 + $diferencia, 'tarjeta' => 0, 'yape' => 0, 'plin' => 0, 'transferencia' => 0, 'tarjeta_regalo' => 0],
    );
}

function revisarCierre(
    array $cuentas = [],
    int $cola = 0,
    bool $hayRed = true,
    int $diferencia = 0,
    int $tope = 500,
    bool $autorizado = false,
    int $previas = 0,
): RevisionDeCierre {
    return CierreDeTurno::revisar(
        CierreDeTurno::impedimentosPrevios($cuentas, $cola, $hayRed),
        arqueoCon($diferencia),
        $previas,
        $tope,
        $autorizado,
        $hayRed,
    );
}

it('cierra cuando no falta nada', function () {
    $revision = revisarCierre();

    expect($revision->impedimentos)->toBe([])
        ->and($revision->estado)->toBe(EstadoDelTurno::Cerrado);
});

it('no cierra con cuentas por cobrar y dice cuáles', function () {
    $mesa4 = new CuentaPorCobrar('0190-a', 'Mesa 4', 8450);
    $mesa9 = new CuentaPorCobrar('0190-b', 'Mesa 9', 2100);
    $previos = CierreDeTurno::impedimentosPrevios([$mesa4, $mesa9], 0, true);

    expect($previos->impedimentos)->toBe([ImpedimentoDeCierre::VentasPorCobrar])
        ->and($previos->cuentasPorCobrar)->toBe([$mesa4, $mesa9])
        ->and(revisarCierre(cuentas: [$mesa4])->estado)->toBe(EstadoDelTurno::Abierto);
});

it('con red no cierra con cola pendiente y dice cuántas operaciones', function () {
    $previos = CierreDeTurno::impedimentosPrevios([], 23, true);

    expect($previos->impedimentos)->toBe([ImpedimentoDeCierre::ColaPendiente])
        ->and($previos->colaPendiente)->toBe(23);
});

it('sin red cierra localmente aunque haya cola', function () {
    $revision = revisarCierre(cola: 23, hayRed: false);

    expect($revision->impedimentos)->toBe([])
        ->and($revision->estado)->toBe(EstadoDelTurno::CerradoLocal);
});

it('sin red tampoco cierra con cuentas por cobrar', function () {
    $revision = revisarCierre(cuentas: [new CuentaPorCobrar('0190-a', null, 100)], cola: 5, hayRed: false);

    expect($revision->impedimentos)->toBe([ImpedimentoDeCierre::VentasPorCobrar]);
});

it('informa todos los impedimentos previos a la vez', function () {
    $revision = revisarCierre(cuentas: [new CuentaPorCobrar('0190-a', 'Mesa 1', 100)], cola: 1);

    expect($revision->impedimentos)->toBe([ImpedimentoDeCierre::VentasPorCobrar, ImpedimentoDeCierre::ColaPendiente]);
});

it('exige autorización solo cuando el faltante supera el tope', function (int $diferencia, bool $autorizado, bool $cierra) {
    $revision = revisarCierre(diferencia: $diferencia, autorizado: $autorizado);

    expect($revision->impedimentos)->toBe($cierra ? [] : [ImpedimentoDeCierre::FaltanteSinAutorizacion]);
})->with([
    'igual al tope' => [-500, false, true],
    'un céntimo sobre el tope' => [-501, false, false],
    'sobre el tope con autorización' => [-501, true, true],
    'un sobrante grande' => [90000, false, true],
]);

it('sin red también exige la autorización del faltante', function () {
    expect(revisarCierre(hayRed: false, diferencia: -501)->impedimentos)
        ->toBe([ImpedimentoDeCierre::FaltanteSinAutorizacion]);
});

it('no revela el faltante mientras el turno no puede cerrar por otra causa', function () {
    $revision = revisarCierre(cola: 1, diferencia: -9000);

    expect($revision->impedimentos)->toBe([ImpedimentoDeCierre::ColaPendiente]);
});

it('la autorización no salta las cuentas ni la cola', function () {
    expect(revisarCierre(cola: 1, autorizado: true)->estado)->toBe(EstadoDelTurno::Abierto);
});

it('una segunda declaración exige autorización aunque cuadre', function (int $previas, bool $autorizado, array $impedimentos) {
    expect(revisarCierre(previas: $previas, autorizado: $autorizado)->impedimentos)->toBe($impedimentos);
})->with([
    'primera' => [0, false, []],
    'segunda sin autorización' => [1, false, [ImpedimentoDeCierre::SegundaDeclaracionSinAutorizacion]],
    'segunda autorizada' => [1, true, []],
    'tercera sin autorización' => [2, false, [ImpedimentoDeCierre::SegundaDeclaracionSinAutorizacion]],
]);

it('la autorización de la segunda declaración también cubre su faltante', function () {
    expect(revisarCierre(diferencia: -9000, autorizado: true, previas: 1)->estado)->toBe(EstadoDelTurno::Cerrado);
});

it('sin red también exige autorizar la segunda declaración', function () {
    expect(revisarCierre(hayRed: false, previas: 1)->estado)->toBe(EstadoDelTurno::Abierto);
});

it('muestra la diferencia solo cuando la declaración cuenta', function (array $datos, bool $seMuestra) {
    expect(revisarCierre(...$datos)->arqueo !== null)->toBe($seMuestra);
})->with([
    'cierra' => [[], true],
    'faltante sin autorización' => [['diferencia' => -501], true],
    'cola pendiente' => [['cola' => 1, 'diferencia' => -501], false],
    'segunda sin autorización' => [['previas' => 1, 'diferencia' => -501], false],
]);

it('el faltante y la segunda declaración piden el mismo permiso', function () {
    $permisos = array_map(fn (ImpedimentoDeCierre $impedimento) => $impedimento->permiso()?->value, ImpedimentoDeCierre::cases());

    expect(array_combine(array_column(ImpedimentoDeCierre::cases(), 'value'), $permisos))->toBe([
        'ventas_por_cobrar' => null,
        'cola_pendiente' => null,
        'faltante_sin_autorizacion' => 'turno.cerrar_con_faltante',
        'segunda_declaracion_sin_autorizacion' => 'turno.cerrar_con_faltante',
    ]);
});

it('rechaza una cola, un tope o declaraciones negativos', function (array $datos) {
    expect(fn () => revisarCierre(...$datos))->toThrow(CajaInvalida::class);
})->with([[['cola' => -1]], [['tope' => -1]], [['previas' => -1]]]);
