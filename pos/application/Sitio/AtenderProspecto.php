<?php

namespace Pos\Application\Sitio;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Interno\Operador;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Sitio\Prospecto;

final class AtenderProspecto
{
    /** @param  array<string, mixed>  $cambios */
    public static function aplicar(int $id, array $cambios): Prospecto
    {
        return DB::transaction(function () use ($id, $cambios): Prospecto {
            $prospecto = Prospecto::query()->lockForUpdate()->findOrFail($id);
            $nota = $cambios['nota'] ?? null;
            $prospecto->fill(Arr::except($cambios, 'nota'));
            if ($prospecto->estado !== 'perdido') {
                $prospecto->motivo_perdida = null;
            } elseif ($prospecto->motivo_perdida === null) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['motivo_perdida' => 'Elige por qué se perdió.']);
            }
            $cambioDeEtapa = $prospecto->isDirty('estado');
            $prospecto->save();
            if ($cambioDeEtapa || $nota !== null) {
                DB::table('prospecto_nota')->insert([
                    'prospecto_id' => $id, 'autor' => Operador::query()->findOrFail(EquipoInterno::exigir())->nombre,
                    'texto' => $nota ?? '', 'estado_nuevo' => $cambioDeEtapa ? $prospecto->estado : null,
                ]);
            }

            return $prospecto;
        });
    }
}
