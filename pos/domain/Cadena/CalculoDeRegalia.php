<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\Costo;

final readonly class CalculoDeRegalia
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    public int $regaliaCent;

    public int $marketingCent;

    public int $totalCent;

    public function __construct(
        public int $ventaNetaCent,
        public int $regaliaBp,
        public int $marketingBp,
    ) {
        $this->regaliaCent = self::parte($ventaNetaCent, $regaliaBp);
        $this->marketingCent = self::parte($ventaNetaCent, $marketingBp);
        $this->totalCent = EnteroExacto::sumar($this->regaliaCent, $this->marketingCent);
    }

    private static function parte(int $ventaNetaCent, int $puntosBasicos): int
    {
        return Costo::dividir(EnteroExacto::multiplicar(max(0, $ventaNetaCent), $puntosBasicos), self::PUNTOS_BASICOS_POR_ENTERO);
    }
}
