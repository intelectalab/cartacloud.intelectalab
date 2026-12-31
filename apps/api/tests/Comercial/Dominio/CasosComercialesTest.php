<?php

use Tests\Comercial\Dominio\AdaptadorComercial;

function casosComerciales(): array
{
    $ruta = dirname(__DIR__, 5).'/packages/casos-calculo/casos-calculo.json';
    $casos = json_decode(file_get_contents($ruta), true, flags: JSON_THROW_ON_ERROR)['casos'];

    $comerciales = array_filter($casos, fn (array $caso) => in_array($caso['operacion'], AdaptadorComercial::OPERACIONES, true));

    return array_map(fn (array $caso) => [$caso], array_column($comerciales, null, 'id'));
}

it('lee los 50 casos', fn () => expect(casosComerciales())->toHaveCount(50));

it('da el resultado esperado', function (array $caso) {
    expect(AdaptadorComercial::resolver($caso))->toBe(array_intersect_key($caso, ['esperado' => true, 'rechazo' => true]));
})->with(fn () => casosComerciales());

it('reparte cada descuento sin perder un céntimo', function (array $caso) {
    $resultado = AdaptadorComercial::resolver($caso)['esperado'];
    foreach ($resultado['promociones'] as ['promocion_id' => $id, 'descuento_cent' => $descuento]) {
        $suyas = array_filter($resultado['lineas'], fn (array $linea) => $linea['promocion_id'] === $id);
        expect(array_sum(array_column($suyas, 'descuento_cent')))->toBe($descuento);
    }
})->with(fn () => array_filter(casosComerciales(), fn (array $caso) => $caso[0]['operacion'] === 'promociones' && ($caso[0]['esperado']['promociones'] ?? []) !== []));
