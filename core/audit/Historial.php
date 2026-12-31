<?php

namespace Core\Audit;

use Illuminate\Database\Eloquent\Builder;

final class Historial
{
    /** @return Builder<RegistroDeBitacora> */
    public static function consulta(): Builder
    {
        return RegistroDeBitacora::query()->select(['id', 'creado_en', 'accion', 'objeto_tipo', 'local_id', 'usuario_id']);
    }
}
