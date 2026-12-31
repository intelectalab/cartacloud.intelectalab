<?php

namespace Pos\Infrastructure\Costeo;

use Pos\Domain\Costeo\Margen;

final readonly class PlatoDeCarta
{
    /** @param  list<int>  $sinCosto */
    public function __construct(
        public int $productoId,
        public int $categoriaId,
        public string $nombre,
        public int $precioCent,
        public int $valorVentaCent,
        public ?int $versionDeRecetaId,
        public ?int $costoMc,
        public array $sinCosto,
        public ?Margen $margen,
    ) {}
}
