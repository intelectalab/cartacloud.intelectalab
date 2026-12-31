<?php

use Pos\Domain\Precios\EleccionDePrecio;
use Pos\Domain\Precios\PrecioDeLista;

dataset('ventas', function () {
    $archivo = json_decode(file_get_contents(dirname(__DIR__, 4).'/packages/casos-calculo/eleccion-de-precio.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($archivo['casos'] as $caso) {
        yield $caso['descripcion'] => [$caso];
    }
});

it('gana la lista más específica', function (array $caso) {
    $precios = array_map(fn (array $precio) => new PrecioDeLista(...array_values($precio)), $caso['precios']);

    expect(EleccionDePrecio::para($caso['local_id'], $caso['canal'], $precios)?->listaId)->toBe($caso['lista_elegida']);
})->with('ventas');
