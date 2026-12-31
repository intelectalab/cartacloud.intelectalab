<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use DomainException;

final class CosteoInvalido extends DomainException
{
    public function __construct(public readonly MotivoDeCosteoInvalido $motivo)
    {
        parent::__construct($motivo->value);
    }

    public static function si(bool $invalido, MotivoDeCosteoInvalido $motivo): void
    {
        if ($invalido) {
            throw new self($motivo);
        }
    }
}
