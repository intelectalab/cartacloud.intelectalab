<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

use Pos\Domain\Caja\Pago;
use Pos\Domain\Calculo\Recargo;

final readonly class VentaDeclarada
{
    /**
     * @param  list<LineaDeclarada>  $lineas
     * @param  list<Pago>  $pagos
     */
    public function __construct(
        public array $lineas,
        public array $pagos,
        public TotalesDeclarados $totales,
        public int $bolsas,
        public ?Recargo $recargo,
        public ?int $efectivoRecibidoCent,
        public ?int $vueltoCent,
    ) {}
}
