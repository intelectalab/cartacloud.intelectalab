<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

readonly class TiempoConCosto
{
    private const int SEGUNDOS_POR_HORA = 3600;

    public function __construct(
        public int $segundos,
        public int $costoHoraCent,
    ) {
        if ($segundos < 0 || $costoHoraCent < 0) {
            throw new PersonalInvalido(MotivoDePersonal::MontoInvalido);
        }
    }

    public function costoCent(): int
    {
        return Redondeo::dividir(
            EnteroExacto::multiplicar($this->costoHoraCent, $this->segundos),
            self::SEGUNDOS_POR_HORA,
        );
    }
}
