<?php

use Pos\Domain\Cadena\CalculoDeRegalia;
use Pos\Domain\Cadena\EstadoDePedido;
use Pos\Domain\Cadena\ItemDeLista;
use Pos\Domain\Cadena\MesDeRegalia;
use Pos\Domain\Cadena\MomentoDeLista;
use Pos\Domain\Cadena\RendimientoDeLote;
use Pos\Domain\Cadena\RespuestaDeItem;
use Pos\Domain\Cadena\RevisionDeLista;

function revision(MomentoDeLista $momento, array $respuestas): RevisionDeLista
{
    return new RevisionDeLista($momento, [
        new ItemDeLista(1, true, false, 3),
        new ItemDeLista(2, true, true, 1),
        new ItemDeLista(3, false, false, 1),
    ], $respuestas);
}

it('no deja firmar mientras falte un punto obligatorio o su foto', function (MomentoDeLista $momento, array $respuestas, array $faltan) {
    expect(revision($momento, $respuestas)->faltan())->toBe($faltan);
})->with([
    'sin responder' => [MomentoDeLista::Cierre, [], [1, 2]],
    'sin cumplir' => [MomentoDeLista::Cierre, [1 => new RespuestaDeItem(false, false), 2 => new RespuestaDeItem(true, true)], [1]],
    'sin foto' => [MomentoDeLista::Cierre, [1 => new RespuestaDeItem(true, false), 2 => new RespuestaDeItem(true, false)], [2]],
    'completa' => [MomentoDeLista::Cierre, [1 => new RespuestaDeItem(true, false), 2 => new RespuestaDeItem(true, true)], []],
    'auditoría con puntos sin cumplir' => [MomentoDeLista::Auditoria, [1 => new RespuestaDeItem(false, false), 2 => new RespuestaDeItem(false, false)], []],
    'auditoría sin responder' => [MomentoDeLista::Auditoria, [1 => new RespuestaDeItem(false, false)], [2]],
]);

it('el puntaje es el peso cumplido entre el peso total', function () {
    expect(revision(MomentoDeLista::Auditoria, [1 => new RespuestaDeItem(true, false), 2 => new RespuestaDeItem(false, false)])->puntajeBp())->toBe(6000);
    expect(revision(MomentoDeLista::Auditoria, [])->puntajeBp())->toBe(0);
});

it('calcula regalía y marketing sobre la venta neta', function (int $venta, int $regalia, int $marketing) {
    $calculo = new CalculoDeRegalia($venta, 550, 200);

    expect([$calculo->regaliaCent, $calculo->marketingCent, $calculo->totalCent])->toBe([$regalia, $marketing, $regalia + $marketing]);
})->with([[1000000, 55000, 20000], [101, 6, 2], [0, 0, 0], [-5000, 0, 0]]);

it('el mes empieza cuando empieza el contrato', function () {
    expect(MesDeRegalia::de('2026-02', '2026-02-10'))->toEqual(MesDeRegalia::de('2026-02', '2026-02-10'));
    $mes = MesDeRegalia::de('2026-02', '2026-02-10');
    expect([$mes->desde, $mes->hasta, $mes->termino('2026-02-28'), $mes->termino('2026-03-01')])->toBe(['2026-02-10', '2026-02-28', false, true]);
    expect(MesDeRegalia::de('2026-01', '2026-02-10'))->toBeNull();
    expect(MesDeRegalia::anteriorA('2026-03-31'))->toBe('2026-02');
});

it('la merma del lote sale de lo realmente producido', function () {
    $lote = RendimientoDeLote::deTandas(10000, 2000, 18500);

    expect([$lote->teoricoMil, $lote->mermaMil, $lote->mermaBp])->toBe([20000, 1500, 750]);
});

it('una sola línea distinta marca la diferencia', function () {
    expect(EstadoDePedido::alRecibir([['despachado' => 5, 'recibido' => 5]]))->toBe(EstadoDePedido::Recibido);
    expect(EstadoDePedido::alRecibir([['despachado' => 5, 'recibido' => 5], ['despachado' => 5, 'recibido' => 4]]))->toBe(EstadoDePedido::ConDiferencia);
});
