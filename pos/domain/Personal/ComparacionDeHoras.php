<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class ComparacionDeHoras
{
    /**
     * @param  list<TurnoProgramado>  $programados
     * @param  list<HorasDePersona>  $trabajadas
     * @return list<HorasComparadas>
     */
    public static function calcular(array $programados, array $trabajadas): array
    {
        $programadosSeg = self::sumarPorPersona($programados);
        $trabajadosSeg = self::sumarPorPersona($trabajadas);
        $personas = array_keys($programadosSeg + $trabajadosSeg);
        sort($personas);

        return array_map(fn (int $personaId) => new HorasComparadas(
            $personaId,
            $programadosSeg[$personaId] ?? 0,
            $trabajadosSeg[$personaId] ?? 0,
        ), $personas);
    }

    /**
     * @param  list<TurnoProgramado>|list<HorasDePersona>  $tiempos
     * @return array<int, int>
     */
    private static function sumarPorPersona(array $tiempos): array
    {
        $segundos = [];
        foreach ($tiempos as $tiempo) {
            $segundos[$tiempo->personaId] = ($segundos[$tiempo->personaId] ?? 0) + $tiempo->segundos;
        }

        return $segundos;
    }
}
