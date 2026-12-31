<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class DotacionSugerida
{
    public const int DIAS_NECESARIOS = 14;

    private const int SEGUNDOS_POR_HORA = 3600;

    /**
     * @param  array<string, int>  $segundosPorDia
     * @param  array<string, int>  $cuentasPorDia
     */
    public static function desde(array $segundosPorDia, array $cuentasPorDia): self
    {
        $dias = array_keys(array_filter(
            $segundosPorDia,
            fn (int $segundos, string $dia): bool => $segundos > 0 && ($cuentasPorDia[$dia] ?? 0) > 0,
            ARRAY_FILTER_USE_BOTH,
        ));

        return new self(
            count($dias),
            array_sum(array_map(fn (string $dia): int => $segundosPorDia[$dia], $dias)),
            array_sum(array_map(fn (string $dia): int => $cuentasPorDia[$dia], $dias)),
        );
    }

    private function __construct(public int $dias, private int $segundos, private int $cuentas) {}

    public function diasQueFaltan(): int
    {
        return max(0, self::DIAS_NECESARIOS - $this->dias);
    }

    public function personasPara(int $cuentasPrevistas): ?int
    {
        if ($this->diasQueFaltan() > 0) {
            return null;
        }
        $divisor = EnteroExacto::multiplicar($this->cuentas, self::SEGUNDOS_POR_HORA);

        return intdiv(EnteroExacto::multiplicar($cuentasPrevistas, $this->segundos) + $divisor - 1, $divisor);
    }
}
