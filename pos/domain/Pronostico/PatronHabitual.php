<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

use Pos\Domain\Calculo\Redondeo;

final readonly class PatronHabitual
{
    private const int DIAS_NECESARIOS = 4;

    private const int DESVIACIONES_EN_MILESIMAS = 4448;

    private const int MILESIMAS = 1000;

    private const int CAMBIO_MINIMO_BP = 2500;

    private const int PUNTOS_BASICOS = 10000;

    private function __construct(public int $habitual, private int $margen) {}

    /** @param  list<int>  $anteriores */
    public static function de(array $anteriores, int $margenMinimo = 1): ?self
    {
        if (count($anteriores) < self::DIAS_NECESARIOS) {
            return null;
        }
        $habitual = self::mediana($anteriores);
        $distancia = self::mediana(array_map(fn (int $valor): int => abs($valor - $habitual), $anteriores));

        return new self($habitual, max(
            $margenMinimo,
            Redondeo::dividir($distancia * self::DESVIACIONES_EN_MILESIMAS, self::MILESIMAS),
            Redondeo::dividir(abs($habitual) * self::CAMBIO_MINIMO_BP, self::PUNTOS_BASICOS),
        ));
    }

    public function esAlto(int $valor): bool
    {
        return $valor - $this->habitual > $this->margen;
    }

    public function esBajo(int $valor): bool
    {
        return $this->habitual - $valor > $this->margen;
    }

    /** @param  non-empty-list<int>  $valores */
    private static function mediana(array $valores): int
    {
        sort($valores);
        $mitad = intdiv(count($valores), 2);

        return count($valores) % 2 === 1 ? $valores[$mitad] : Redondeo::dividir($valores[$mitad - 1] + $valores[$mitad], 2);
    }
}
