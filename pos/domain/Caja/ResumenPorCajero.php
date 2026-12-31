<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use DateTimeImmutable;
use Pos\Domain\Calculo\EnteroExacto;

final readonly class ResumenPorCajero
{
    /**
     * @param  list<TurnoCerrado>  $turnos
     * @return list<FilaPorCajero>
     */
    public static function calcular(array $turnos, string $desde, string $hasta): array
    {
        if (! self::esFecha($desde) || ! self::esFecha($hasta) || $desde > $hasta) {
            throw new CajaInvalida(MotivoDeCaja::PeriodoInvalido);
        }

        $porCajero = [];
        foreach ($turnos as $turno) {
            if ($turno->diaOperativo >= $desde && $turno->diaOperativo <= $hasta) {
                $porCajero[$turno->cajeroId][] = $turno;
            }
        }
        ksort($porCajero);

        return array_map(self::fila(...), array_keys($porCajero), array_values($porCajero));
    }

    /** @param  non-empty-list<TurnoCerrado>  $turnos */
    private static function fila(int $cajeroId, array $turnos): FilaPorCajero
    {
        $diferencias = array_column($turnos, 'diferenciaCent');

        return new FilaPorCajero(
            $cajeroId,
            count($turnos),
            EnteroExacto::sumar(...array_map(fn (int $diferencia) => max(0, -$diferencia), $diferencias)),
            EnteroExacto::sumar(...array_map(fn (int $diferencia) => max(0, $diferencia), $diferencias)),
            EnteroExacto::sumar(...$diferencias),
            EnteroExacto::sumar(...array_column($turnos, 'recargoCent')),
        );
    }

    private static function esFecha(string $fecha): bool
    {
        $leida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        return $leida !== false && $leida->format('Y-m-d') === $fecha;
    }
}
