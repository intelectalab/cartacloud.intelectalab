<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

final readonly class Anomalia
{
    public function __construct(
        public TipoDeAnomalia $tipo,
        public string $dia,
        public int $valor,
        public int $habitual,
    ) {}
}
