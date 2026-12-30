<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

use DomainException;

final class CalculoInvalido extends DomainException
{
    public function __construct(public readonly MotivoDeRechazo $motivo)
    {
        parent::__construct($motivo->value);
    }
}
