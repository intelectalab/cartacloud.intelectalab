<?php

namespace Pos\Api\Reportes;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\Request;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Reportes\Periodo;

final class PeriodoPedido
{
    private const int DIAS_COMO_MAXIMO = 366;

    public static function de(Request $peticion): Periodo
    {
        $peticion->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $localId = self::local($peticion);
        $hoy = $localId === null ? now(Calendario::ZONA)->toDateString() : Calendario::diaOperativo($localId);
        $desde = $peticion->string('desde', $hoy)->toString();
        $hasta = $peticion->string('hasta', $hoy)->toString();
        $motivo = match (true) {
            $peticion->filled('desde') !== $peticion->filled('hasta') => 'Elige la fecha inicial y la final.',
            $hasta < $desde => 'Elige una fecha igual o posterior a la inicial.',
            CarbonImmutable::parse($desde)->diffInDays(CarbonImmutable::parse($hasta)) >= self::DIAS_COMO_MAXIMO => 'Elige como máximo un año.',
            default => null,
        };

        return $motivo === null ? new Periodo($localId, $desde, $hasta) : throw Problema::de(CodigoDeError::DatosInvalidos, ['hasta' => $motivo]);
    }

    public static function local(Request $peticion): ?int
    {
        return $peticion->filled('local_id') ? $peticion->integer('local_id') : null;
    }
}
