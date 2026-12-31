<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\MotivoDeRechazo;

final readonly class Puntos
{
    public static function porConsumo(int $consumoCent, int $centPorPunto): int
    {
        EnteroExacto::verificar($consumoCent);
        if ($centPorPunto <= 0) {
            throw new CalculoInvalido(MotivoDeRechazo::PuntosInvalidos);
        }

        return intdiv(max(0, $consumoCent), $centPorPunto);
    }
}
