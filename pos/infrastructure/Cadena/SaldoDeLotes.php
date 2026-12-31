<?php

namespace Pos\Infrastructure\Cadena;

final class SaldoDeLotes
{
    /**
     * @param  list<Lote>  $lotes
     * @return array<int, int>
     */
    public static function de(array $lotes): array
    {
        $despachado = LineaDePedido::query()->whereIn('lote_id', array_map(fn (Lote $lote): int => $lote->id, $lotes))
            ->groupBy('lote_id')->selectRaw('lote_id, sum(despachado_mil)::bigint as total')->pluck('total', 'lote_id');
        $saldos = [];
        foreach ($lotes as $lote) {
            $saldos[$lote->id] = $lote->producido_mil - (int) ($despachado[$lote->id] ?? 0);
        }

        return $saldos;
    }
}
