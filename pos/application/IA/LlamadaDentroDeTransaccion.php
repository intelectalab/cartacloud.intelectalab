<?php

namespace Pos\Application\IA;

use LogicException;

final class LlamadaDentroDeTransaccion extends LogicException
{
    public function __construct()
    {
        parent::__construct('La IA se llama fuera de una transacción: esperaría con filas bloqueadas y se perdería el registro del gasto.');
    }
}
