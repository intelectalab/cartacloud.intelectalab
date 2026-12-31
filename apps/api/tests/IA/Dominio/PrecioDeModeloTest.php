<?php

use Pos\Domain\IA\PrecioDeModelo;
use Pos\Domain\IA\Uso;

it('convierte tokens en milésimos de céntimo y redondea hacia arriba', function (int $entrada, int $salida, int $costo) {
    $precio = new PrecioDeModelo(entrada: 100_000, salida: 500_000, solesPorDolar: 35_000);

    expect($precio->costoMc(new Uso($entrada, $salida)))->toBe($costo);
})->with([
    'sin uso' => [0, 0, 0],
    'un token' => [1, 0, 1],
    'un millón de entrada cuesta 35 céntimos' => [1_000_000, 0, 35_000],
    'un millón de salida cuesta S/ 1.75' => [0, 1_000_000, 175_000],
    'llamada típica' => [2_000, 500, 158],
]);
