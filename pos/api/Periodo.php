<?php

namespace Pos\Api;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Pos\Infrastructure\Costeo\Calendario;

final readonly class Periodo
{
    private const int DIAS_COMO_MAXIMO = 366;

    private function __construct(public ?int $localId, public string $desde, public string $hasta) {}

    public static function de(Request $peticion): self
    {
        $peticion->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d']]);
        $hoy = new DateTimeImmutable('now', new DateTimeZone(Calendario::ZONA))->format('Y-m-d');
        $desde = $peticion->string('desde')->value() ?: $hoy;
        $hasta = $peticion->string('hasta')->value() ?: $hoy;
        if ($desde > $hasta) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['hasta' => 'Elige una fecha final igual o posterior a la inicial.']);
        }
        if ((int) new DateTimeImmutable($desde)->diff(new DateTimeImmutable($hasta))->days >= self::DIAS_COMO_MAXIMO) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['hasta' => 'Elige un periodo de un año como máximo.']);
        }

        return new self($peticion->filled('local_id') ? $peticion->integer('local_id') : null, $desde, $hasta);
    }
}
