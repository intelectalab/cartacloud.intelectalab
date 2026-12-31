<?php

use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\DiaOperativo;

function instante(string $utc): DateTimeImmutable
{
    return new DateTimeImmutable($utc, new DateTimeZone('UTC'));
}

it('una venta a la 1:30 va al día operativo anterior y su comprobante lleva la fecha calendario', function () {
    $venta = instante('2026-12-06 06:30:00');

    expect(DiaOperativo::de($venta, 'America/Lima', '05:00'))->toBe('2026-12-05')
        ->and(DiaOperativo::fechaDeEmision($venta, 'America/Lima'))->toBe('2026-12-06');
});

it('ubica el turno según la hora de corte del local', function (string $utc, string $zona, string $corte, string $dia) {
    expect(DiaOperativo::de(instante($utc), $zona, $corte))->toBe($dia);
})->with([
    'mediodía' => ['2026-12-05 17:00:00', 'America/Lima', '05:00', '2026-12-05'],
    'noche en Lima, otro día en UTC' => ['2026-12-06 02:00:00', 'America/Lima', '05:00', '2026-12-05'],
    'un segundo antes del corte' => ['2026-12-06 09:59:59', 'America/Lima', '05:00', '2026-12-05'],
    'en el corte' => ['2026-12-06 10:00:00', 'America/Lima', '05:00', '2026-12-06'],
    'corte propio del local' => ['2026-12-06 08:30:00', 'America/Lima', '03:00:00', '2026-12-06'],
    'corte a medianoche' => ['2026-12-06 05:00:00', 'America/Lima', '00:00', '2026-12-06'],
    'primero de enero de madrugada' => ['2027-01-01 07:00:00', 'America/Lima', '05:00', '2026-12-31'],
    'primero de marzo de madrugada' => ['2027-03-01 07:00:00', 'America/Lima', '05:00', '2027-02-28'],
    'otra zona' => ['2026-12-06 09:30:00', 'America/Santiago', '05:00', '2026-12-06'],
]);

it('no depende de la zona en que llega el instante', function () {
    $venta = new DateTimeImmutable('2026-12-06T01:30:00-05:00');

    expect(DiaOperativo::de($venta, 'America/Lima', '05:00'))->toBe('2026-12-05');
});

it('rechaza una hora o una zona que no existen', function (string $zona, string $corte, string $motivo) {
    expect(fn () => DiaOperativo::de(instante('2026-12-06 06:30:00'), $zona, $corte))
        ->toThrow(CajaInvalida::class, $motivo);
})->with([
    'hora fuera de rango' => ['America/Lima', '24:00', 'hora_invalida'],
    'hora incompleta' => ['America/Lima', '5', 'hora_invalida'],
    'zona desconocida' => ['America/Miraflores', '05:00', 'zona_invalida'],
]);
