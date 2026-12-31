<?php

namespace Pos\Infrastructure\Costeo;

use Pos\Infrastructure\Carta\ListaDePrecio;

final class ListasDelLocal
{
    /** @return list<ListaDePrecio> */
    public function para(int $localId): array
    {
        return array_values(ListaDePrecio::query()->where(fn ($listas) => $listas->whereNull('local_id')->orWhere('local_id', $localId))
            ->orderByRaw("coalesce(canal, 'salon') <> 'salon'")->orderByRaw('local_id is null')->orderByRaw('canal is null')->orderBy('id')->get()->all());
    }
}
