<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

use Pos\Domain\Reportes\Proporcion;

final readonly class RevisionDeLista
{
    /**
     * @param  list<ItemDeLista>  $items
     * @param  array<int, RespuestaDeItem>  $respuestas
     */
    public function __construct(
        private MomentoDeLista $momento,
        private array $items,
        private array $respuestas,
    ) {}

    /** @return list<int> */
    public function faltan(): array
    {
        return array_values(array_map(
            fn (ItemDeLista $item): int => $item->id,
            array_filter($this->items, fn (ItemDeLista $item): bool => ! $this->resuelto($item)),
        ));
    }

    public function puntajeBp(): int
    {
        $total = 0;
        $logrado = 0;
        foreach ($this->items as $item) {
            $total += $item->peso;
            $logrado += ($this->respuestas[$item->id] ?? null)?->cumple === true ? $item->peso : 0;
        }

        return Proporcion::enPuntosBasicos($logrado, $total) ?? 0;
    }

    private function resuelto(ItemDeLista $item): bool
    {
        $respuesta = $this->respuestas[$item->id] ?? null;
        if ($respuesta === null) {
            return ! $item->obligatorio;
        }
        if ($item->exigeFoto && $respuesta->cumple && ! $respuesta->conFoto) {
            return false;
        }

        return $respuesta->cumple || ! $item->obligatorio || $this->momento->admiteObligatoriosSinCumplir();
    }
}
