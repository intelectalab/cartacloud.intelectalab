<?php

namespace Pos\Infrastructure\Sincronizacion;

final class BandejaDeRevision
{
    /** @param  array<string, mixed>  $detalle */
    public static function anotar(TipoDeRevision $tipo, int $localId, string $referenciaTipo, string $referenciaId, array $detalle): void
    {
        Revision::query()->create([
            'local_id' => $localId, 'tipo' => $tipo->value, 'referencia_tipo' => $referenciaTipo, 'referencia_id' => $referenciaId, 'detalle' => $detalle,
        ]);
    }

    public static function resolver(TipoDeRevision $tipo, string $referenciaTipo, string $referenciaId): void
    {
        Revision::query()->where(['tipo' => $tipo->value, 'referencia_tipo' => $referenciaTipo, 'referencia_id' => $referenciaId])
            ->whereNull('resuelto_en')->update(['resuelto_en' => now()]);
    }
}
