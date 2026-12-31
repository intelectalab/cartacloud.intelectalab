<?php

namespace Pos\Application\Costeo;

final readonly class ProduccionAsentada
{
    public function __construct(
        public string $id,
        public int $versionId,
        public int $rendimientoMil,
        public int $costoTotalCent,
        public int $costoUnitMc,
    ) {}
}
