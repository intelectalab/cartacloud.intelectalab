<?php

use Pos\Domain\Canales\CanalPropio;
use Pos\Domain\Canales\CupoDeMesas;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Domain\Canales\FranjasDeReserva;
use Pos\Domain\Canales\SeleccionDeOpciones;
use Pos\Domain\Canales\TiempoDeEspera;

it('sienta a los grupos en las mesas que hay', function (array $mesas, array $grupos, bool $alcanza) {
    expect(CupoDeMesas::alcanza($mesas, $grupos))->toBe($alcanza);
})->with([
    'una mesa justa' => [[4], [4], true],
    'sin mesas' => [[], [1], false],
    'el grupo chico no quita la mesa grande' => [[2, 6], [2, 6], true],
    'dos grupos y una mesa' => [[4], [2, 2], false],
    'un grupo grande junta mesas' => [[4, 4, 2], [8, 2], true],
    'juntar mesas deja sin lugar a otro' => [[4, 4], [8, 2], false],
    'más personas que asientos' => [[4, 4], [9], false],
]);

it('calcula las horas para reservar', function () {
    expect(FranjasDeReserva::entre('12:00:00', '13:15', 30))->toBe(['12:00', '12:30', '13:00'])
        ->and(FranjasDeReserva::entre('20:00', '20:00', 30))->toBe(['20:00']);
});

it('estima la espera con la rotación y las mesas del mismo tamaño', function (int $personas, array $delante, array $mesas, array $rotacion, ?int $minutos) {
    expect(TiempoDeEspera::estimar($personas, $delante, $mesas, $rotacion))->toBe($minutos);
})->with([
    'primero de la fila' => [2, [], [0 => 3], [0 => 60], 20],
    'con dos grupos delante' => [2, [2, 1], [0 => 3], [0 => 60], 60],
    'redondea hacia arriba' => [2, [], [0 => 7], [0 => 60], 9],
    'no cuenta a quien espera otra mesa' => [2, [6], [0 => 1, 2 => 1], [0 => 45], 45],
    'sin mesas chicas usa las que siguen' => [2, [4], [1 => 2], [0 => 40], 40],
    'sin datos suficientes' => [2, [], [0 => 3], [], null],
    'nadie sienta a un grupo tan grande' => [8, [], [0 => 3], [3 => 90], null],
]);

it('exige las opciones obligatorias y nada más', function (array $elegidas, bool $vale) {
    $grupos = [['minimo' => 1, 'maximo' => 1, 'opciones' => [1, 2]], ['minimo' => 0, 'maximo' => 2, 'opciones' => [3, 4, 5]]];
    expect(SeleccionDeOpciones::esValida($grupos, $elegidas))->toBe($vale);
})->with([
    'la obligatoria' => [[1], true],
    'ninguna' => [[], false],
    'dos donde va una' => [[1, 2], false],
    'con extras' => [[2, 3, 5], true],
    'demasiados extras' => [[2, 3, 4, 5], false],
    'una que no es del plato' => [[1, 9], false],
    'repetida' => [[1, 3, 3], false],
]);

it('cada canal avanza por sus estados', function () {
    expect(EstadoDePedido::Listo->siguientes(CanalPropio::Delivery))->toContain(EstadoDePedido::EnCamino)->not->toContain(EstadoDePedido::Entregado)
        ->and(EstadoDePedido::Listo->siguientes(CanalPropio::Kiosco))->toContain(EstadoDePedido::Entregado)->not->toContain(EstadoDePedido::EnCamino)
        ->and(EstadoDePedido::Entregado->siguientes(CanalPropio::Delivery))->toBe([])
        ->and(CanalPropio::QrDeMesa->estadoInicial(true))->toBe(EstadoDePedido::PorConfirmar)
        ->and(CanalPropio::QrDeMesa->estadoInicial(false))->toBe(EstadoDePedido::Recibido)
        ->and(CanalPropio::Delivery->estadoInicial(false))->toBe(EstadoDePedido::PorConfirmar);
});
