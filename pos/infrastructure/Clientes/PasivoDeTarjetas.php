<?php

namespace Pos\Infrastructure\Clientes;

use Illuminate\Support\Collection;
use Pos\Domain\Clientes\TramoDeAntiguedad;
use Pos\Infrastructure\Costeo\Calendario;

final class PasivoDeTarjetas
{
    /** @return array{saldo_total_cent: int, tarjetas: int, saldo_vencido_cent: int, tarjetas_vencidas: int, por_antiguedad: list<array{tramo: string, saldo_cent: int, tarjetas: int}>} */
    public static function calcular(): array
    {
        $hoy = now(Calendario::ZONA)->toDateString();
        $dias = "(?::date - (creada_en at time zone '".Calendario::ZONA."')::date)";
        $filas = TarjetaDeRegalo::query()->toBase()->where('saldo_cent', '>', 0)->whereNull('anulada_en')
            ->selectRaw("$dias as dias, coalesce(vence_en < ?::date, false) as vencida, sum(saldo_cent)::bigint as saldo_cent, count(*) as tarjetas", [$hoy, $hoy])
            ->groupByRaw('1, 2')->get();
        [$vencidas, $vigentes] = $filas->partition(fn (object $fila): bool => (bool) $fila->vencida);
        $suma = fn (Collection $grupo, string $columna): int => (int) $grupo->sum(fn (object $fila): int => (int) $fila->$columna);

        return [
            'saldo_total_cent' => $suma($vigentes, 'saldo_cent'),
            'tarjetas' => $suma($vigentes, 'tarjetas'),
            'saldo_vencido_cent' => $suma($vencidas, 'saldo_cent'),
            'tarjetas_vencidas' => $suma($vencidas, 'tarjetas'),
            'por_antiguedad' => array_map(function (TramoDeAntiguedad $tramo) use ($vigentes, $suma): array {
                $suyas = $vigentes->filter(fn (object $fila): bool => TramoDeAntiguedad::de((int) $fila->dias) === $tramo);

                return ['tramo' => $tramo->value, 'saldo_cent' => $suma($suyas, 'saldo_cent'), 'tarjetas' => $suma($suyas, 'tarjetas')];
            }, TramoDeAntiguedad::cases()),
        ];
    }
}
