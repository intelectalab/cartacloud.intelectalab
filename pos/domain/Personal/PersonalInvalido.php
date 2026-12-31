<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use DomainException;

final class PersonalInvalido extends DomainException
{
    public function __construct(public readonly MotivoDePersonal $motivo)
    {
        parent::__construct($motivo->value);
    }
}
