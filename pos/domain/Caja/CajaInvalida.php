<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use DomainException;

final class CajaInvalida extends DomainException
{
    public function __construct(public readonly MotivoDeCaja $motivo)
    {
        parent::__construct($motivo->value);
    }

    public static function siEsNegativo(int ...$valores): void
    {
        foreach ($valores as $valor) {
            if ($valor < 0) {
                throw new self(MotivoDeCaja::MontoInvalido);
            }
        }
    }
}
