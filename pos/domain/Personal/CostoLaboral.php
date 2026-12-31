<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

final readonly class CostoLaboral
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    public ?bool $superaLaMeta;

    /** @param  list<int>  $costosCent */
    private function __construct(
        public array $costosCent,
        public int $costoCent,
        public int $segundos,
        public ?int $porcentajeBp,
        public ?int $excesoCent,
    ) {
        $this->superaLaMeta = $excesoCent === null ? null : $excesoCent > 0;
    }

    /** @param  list<TiempoConCosto>  $tiempos */
    public static function calcular(array $tiempos, int $ventaCent, ?int $metaBp): self
    {
        if ($ventaCent < 0 || $metaBp < 0) {
            throw new PersonalInvalido(MotivoDePersonal::MontoInvalido);
        }

        $costos = array_map(fn (TiempoConCosto $tiempo) => $tiempo->costoCent(), $tiempos);
        $costo = EnteroExacto::sumar(...$costos);

        return new self(
            $costos,
            $costo,
            EnteroExacto::sumar(...array_map(fn (TiempoConCosto $tiempo) => $tiempo->segundos, $tiempos)),
            $ventaCent === 0
                ? null
                : Redondeo::dividir(EnteroExacto::multiplicar($costo, self::PUNTOS_BASICOS_POR_ENTERO), $ventaCent),
            $ventaCent === 0 || $metaBp === null
                ? null
                : $costo - Redondeo::dividir(EnteroExacto::multiplicar($ventaCent, $metaBp), self::PUNTOS_BASICOS_POR_ENTERO),
        );
    }
}
