<?php

namespace Pos\Application\Sincronizacion;

use Core\Api\Problema;

enum ErrorDeRevision: string
{
    case YaResuelta = 'revision_ya_resuelta';

    public function problema(): Problema
    {
        return new Problema($this, 409, 'Ya estaba resuelto', 'Otra persona ya marcó este caso como resuelto. Actualiza la pantalla para ver su nota.');
    }
}
