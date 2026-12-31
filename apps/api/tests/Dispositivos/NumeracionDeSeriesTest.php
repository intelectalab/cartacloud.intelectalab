<?php

use Pos\Domain\Comprobantes\NumeracionDeSeries;
use Pos\Domain\Comprobantes\SeriesAgotadas;

it('da el siguiente número libre a la factura y a la boleta', function (array $usadas, array $esperadas) {
    expect(NumeracionDeSeries::siguientes(['01' => 'F', '03' => 'B'], $usadas))->toBe($esperadas);
})->with([
    'la primera' => [[], ['01' => 'F001', '03' => 'B001']],
    'después de otras' => [['F001', 'B001', 'F002', 'B002'], ['01' => 'F003', '03' => 'B003']],
    'el número más alto manda, sea de factura o de boleta' => [['F001', 'B009'], ['01' => 'F010', '03' => 'B010']],
    'ignora las que no llevan número' => [['FA01'], ['01' => 'F001', '03' => 'B001']],
]);

it('no vuelve a empezar cuando se acaban', function () {
    NumeracionDeSeries::siguientes(['01' => 'F'], ['F999']);
})->throws(SeriesAgotadas::class);
