<?php

namespace Pos\Infrastructure\Reportes;

use Carbon\CarbonImmutable;

final readonly class Periodo
{
    public function __construct(public ?int $localId, public string $desde, public string $hasta) {}

    public function anterior(): self
    {
        $desde = CarbonImmutable::parse($this->desde);
        $dias = (int) $desde->diffInDays(CarbonImmutable::parse($this->hasta)) + 1;

        return new self($this->localId, $desde->subDays($dias)->toDateString(), $desde->subDay()->toDateString());
    }
}
