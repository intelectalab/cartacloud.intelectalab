<?php

use Tests\Calculo\AdaptadorDeCasos;
use Tests\Comercial\Dominio\AdaptadorComercial;

function casosDeCalculo(): array
{
    $ruta = dirname(__DIR__, 4).'/packages/casos-calculo/casos-calculo.json';
    $casos = json_decode(file_get_contents($ruta), true, flags: JSON_THROW_ON_ERROR)['casos'];

    $deImpuestos = array_filter($casos, fn (array $caso) => ! in_array($caso['operacion'], AdaptadorComercial::OPERACIONES, true));

    return array_map(fn (array $caso) => [$caso], array_column($deImpuestos, null, 'id'));
}

function comprobantesAceptados(): array
{
    return array_filter(
        casosDeCalculo(),
        fn (array $datos) => $datos[0]['operacion'] === 'comprobante' && isset($datos[0]['esperado']),
    );
}

function resultadoDe(array $caso): array
{
    return array_intersect_key($caso, ['esperado' => true, 'rechazo' => true]);
}

function rechazoDe(string $operacion, array $entrada): ?string
{
    return AdaptadorDeCasos::resolver(['operacion' => $operacion, 'entrada' => $entrada])['rechazo'] ?? null;
}

function rechazoDeLinea(array $linea): ?string
{
    return rechazoDe('comprobante', [
        'lineas' => [$linea], 'bolsas' => 0, 'icbper_monto_cent' => 0, 'recargo' => null,
    ]);
}

it('lee los 52 casos', fn () => expect(casosDeCalculo())->toHaveCount(52));

it('da el resultado esperado', function (array $caso) {
    expect(AdaptadorDeCasos::resolver($caso))->toBe(resultadoDe($caso));
})->with(fn () => casosDeCalculo());

it('cuadra cada línea y el total', function (array $caso) {
    ['lineas' => $lineas, 'totales' => $totales] = AdaptadorDeCasos::resolver($caso)['esperado'];
    foreach ($lineas as $linea) {
        expect($linea['valor_venta_cent'] + $linea['igv_cent'])->toBe($linea['total_cent']);
    }
    expect(array_sum(array_column($lineas, 'total_cent')) + $totales['total_icbper_cent'] + $totales['total_recargo_cent'])
        ->toBe($totales['importe_total_cent']);
})->with(fn () => comprobantesAceptados());

it('informa el primer error según el orden acordado', function () {
    $linea = ['precio_unit_cent' => -1, 'cantidad_mil' => 0, 'descuento_cent' => 0, 'afectacion_igv' => '40', 'tasa_bp' => 0];
    expect(rechazoDeLinea($linea))->toBe('afectacion_desconocida')
        ->and(rechazoDeLinea([...$linea, 'afectacion_igv' => '10']))->toBe('cantidad_invalida')
        ->and(rechazoDeLinea([...$linea, 'afectacion_igv' => '10', 'cantidad_mil' => 1000]))->toBe('importe_negativo');
});

it('rechaza datos inválidos de una línea', function (array $cambio, string $codigo) {
    $linea = ['precio_unit_cent' => 2100, 'cantidad_mil' => 1000, 'descuento_cent' => 0, 'afectacion_igv' => '10', 'tasa_bp' => 1050];
    expect(rechazoDeLinea([...$linea, ...$cambio]))->toBe($codigo);
})->with([
    'cantidad negativa' => [['cantidad_mil' => -1], 'cantidad_invalida'],
    'descuento negativo' => [['descuento_cent' => -1], 'importe_negativo'],
    'tasa negativa' => [['tasa_bp' => -1], 'tasa_invalida'],
    'exonerada con tasa' => [['afectacion_igv' => '20'], 'tasa_invalida'],
    'inafecta con tasa' => [['afectacion_igv' => '30'], 'tasa_invalida'],
    'entero demasiado grande antes que afectación' => [['precio_unit_cent' => 9007199254740992, 'afectacion_igv' => '40'], 'fuera_de_rango'],
    'entero negativo demasiado grande' => [['tasa_bp' => -9007199254740992], 'fuera_de_rango'],
]);

it('rechaza datos inválidos del comprobante', function (array $cambio, string $codigo) {
    $linea = ['precio_unit_cent' => 2100, 'cantidad_mil' => 0, 'descuento_cent' => 0, 'afectacion_igv' => '10', 'tasa_bp' => 1050];
    $entrada = ['lineas' => [$linea], 'bolsas' => 0, 'icbper_monto_cent' => 0, 'recargo' => null];
    expect(rechazoDe('comprobante', [...$entrada, ...$cambio]))->toBe($codigo);
})->with([
    'sin líneas antes que bolsas' => [['lineas' => [], 'bolsas' => -1], 'sin_lineas'],
    'bolsas negativas antes que la línea' => [['bolsas' => -1], 'importe_negativo'],
    'monto por bolsa negativo' => [['icbper_monto_cent' => -1], 'importe_negativo'],
    'recargo negativo' => [['recargo' => ['base' => 'con_igv', 'bp' => -1]], 'importe_negativo'],
    'bolsas fuera de rango' => [['bolsas' => 9007199254740992], 'fuera_de_rango'],
    'solo la línea' => [[], 'cantidad_invalida'],
]);

it('rechaza un total que supera el límite', function () {
    $linea = ['precio_unit_cent' => 9007199254740991, 'cantidad_mil' => 1, 'descuento_cent' => 0, 'afectacion_igv' => '20', 'tasa_bp' => 0];
    $entrada = ['lineas' => [$linea], 'bolsas' => 1, 'icbper_monto_cent' => 9007199254740991, 'recargo' => null];
    expect(rechazoDe('comprobante', $entrada))->toBe('fuera_de_rango')
        ->and(rechazoDe('comprobante', [...$entrada, 'bolsas' => 0]))->toBeNull();
});

it('rechaza divisiones inválidas', function (int $total, int $partes, string $codigo) {
    expect(rechazoDe('division', ['total_cent' => $total, 'partes' => $partes]))->toBe($codigo);
})->with([
    'una parte' => [100, 1, 'partes_invalidas'],
    'total negativo' => [-100, 2, 'partes_invalidas'],
    'total fuera de rango' => [9007199254740992, 2, 'fuera_de_rango'],
]);
