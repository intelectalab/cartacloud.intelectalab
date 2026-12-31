<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class Participante
{
    public const int FACTOR_NEUTRO_BP = 10000;

    public function __construct(
        public int $personaId,
        public int $horasMil,
        public int $factorBp = self::FACTOR_NEUTRO_BP,
    ) {
        if ($horasMil < 0) {
            throw new PersonalInvalido(MotivoDePersonal::HorasInvalidas);
        }
        if ($factorBp < 0) {
            throw new PersonalInvalido(MotivoDePersonal::FactorInvalido);
        }
    }
}
