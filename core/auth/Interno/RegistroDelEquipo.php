<?php

namespace Core\Auth\Interno;

use BackedEnum;
use Illuminate\Support\Facades\DB;

final class RegistroDelEquipo
{
    /** @param  array<string, mixed>  $detalle */
    public static function anotar(BackedEnum $accion, string $objeto, array $detalle = []): void
    {
        DB::table('nucleo.operador_accion')->insert([
            'operador_id' => EquipoInterno::id(), 'accion' => $accion->value, 'objeto' => $objeto,
            'detalle' => $detalle === [] ? null : json_encode($detalle, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    public static function quien(): string
    {
        return Operador::query()->findOrFail(EquipoInterno::exigir())->nombre;
    }
}
