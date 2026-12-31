<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class AlertaDePrecio
{
    public const int UMBRAL_POR_DEFECTO_BP = 1000;

    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    private function __construct(
        public ?int $variacionBp,
        public bool $superaUmbral,
    ) {}

    public static function comparar(?int $anteriorCent, int $nuevoCent, int $umbralBp = self::UMBRAL_POR_DEFECTO_BP): self
    {
        CosteoInvalido::si($umbralBp < 0, MotivoDeCosteoInvalido::UmbralInvalido);
        CosteoInvalido::si(($anteriorCent ?? 0) < 0 || $nuevoCent < 0, MotivoDeCosteoInvalido::ImporteNegativo);
        if ($anteriorCent === null || $anteriorCent === 0) {
            return new self(null, false);
        }

        $aumento = EnteroExacto::multiplicar($nuevoCent - $anteriorCent, self::PUNTOS_BASICOS_POR_ENTERO);

        return new self(
            Costo::dividir($aumento, $anteriorCent),
            $aumento > EnteroExacto::multiplicar($anteriorCent, $umbralBp),
        );
    }

    /**
     * @param  list<PlatoAfectado>  $platos
     * @return list<PlatoAfectado>
     */
    public static function platosCuyoMargenCae(array $platos): array
    {
        return array_values(array_filter($platos, fn (PlatoAfectado $plato) => $plato->margenCae()));
    }
}
