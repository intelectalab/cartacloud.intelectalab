<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use Pos\Domain\Caja\DiaOperativo;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

final readonly class HorasTrabajadas
{
    private const int MILESIMAS_POR_HORA = 1000;

    private const int SEGUNDOS_POR_HORA = 3600;

    /**
     * @param  list<Marcacion>  $marcas
     * @return list<HorasDePersona>
     */
    public static function calcular(array $marcas): array
    {
        usort($marcas, fn (Marcacion $a, Marcacion $b) => [$a->personaId, $a->ocurridoEn, $a->tipo === TipoDeMarcacion::Entrada]
            <=> [$b->personaId, $b->ocurridoEn, $b->tipo === TipoDeMarcacion::Entrada]);

        $porPersona = [];
        foreach ($marcas as $marca) {
            $porPersona[$marca->personaId][] = $marca;
        }

        return array_map(self::emparejar(...), array_keys($porPersona), array_values($porPersona));
    }

    /**
     * @param  list<Marcacion>  $marcas
     * @return list<HorasDePersona>
     */
    public static function delPeriodo(array $marcas, string $desde, string $hasta, string $zona, string $horaDeCorte): array
    {
        $enPeriodo = function (Marcacion $marca) use ($desde, $hasta, $zona, $horaDeCorte): bool {
            $dia = DiaOperativo::de($marca->ocurridoEn, $zona, $horaDeCorte);

            return $dia >= $desde && $dia <= $hasta;
        };
        $horas = array_map(fn (HorasDePersona $persona) => new HorasDePersona(
            $persona->personaId,
            array_values(array_filter($persona->tramos, fn (TramoTrabajado $tramo) => $enPeriodo($tramo->entrada))),
            array_values(array_filter($persona->sinPareja, $enPeriodo)),
        ), self::calcular($marcas));

        return array_values(array_filter(
            $horas,
            fn (HorasDePersona $persona) => $persona->tramos !== [] || $persona->sinPareja !== [],
        ));
    }

    public static function enMilesimos(int $segundos): int
    {
        return Redondeo::dividir(
            EnteroExacto::multiplicar($segundos, self::MILESIMAS_POR_HORA),
            self::SEGUNDOS_POR_HORA,
        );
    }

    /** @param  non-empty-list<Marcacion>  $marcas */
    private static function emparejar(int $personaId, array $marcas): HorasDePersona
    {
        $tramos = [];
        $sinPareja = [];
        $abierta = null;
        foreach ($marcas as $marca) {
            if ($marca->tipo === TipoDeMarcacion::Entrada) {
                $sinPareja[] = $abierta;
                $abierta = $marca;
            } elseif ($abierta === null) {
                $sinPareja[] = $marca;
            } else {
                $tramos[] = new TramoTrabajado($abierta, $marca);
                $abierta = null;
            }
        }
        $sinPareja[] = $abierta;

        return new HorasDePersona($personaId, $tramos, array_values(array_filter($sinPareja)));
    }
}
