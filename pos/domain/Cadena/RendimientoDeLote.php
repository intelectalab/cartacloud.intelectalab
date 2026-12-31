<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Reportes\Proporcion;

final readonly class RendimientoDeLote
{
    private const int MILESIMAS_POR_TANDA = 1000;

    public int $teoricoMil;

    public int $mermaMil;

    public ?int $mermaBp;

    private function __construct(int $teoricoMil, public int $producidoMil)
    {
        $this->teoricoMil = $teoricoMil;
        $this->mermaMil = EnteroExacto::sumar($teoricoMil, -$producidoMil);
        $this->mermaBp = Proporcion::enPuntosBasicos($this->mermaMil, $teoricoMil);
    }

    public static function deTandas(int $rendimientoMil, int $tandasMil, int $producidoMil): self
    {
        return new self(Costo::dividir(EnteroExacto::multiplicar($rendimientoMil, $tandasMil), self::MILESIMAS_POR_TANDA), $producidoMil);
    }

    public static function guardado(int $teoricoMil, int $producidoMil): self
    {
        return new self($teoricoMil, $producidoMil);
    }
}
