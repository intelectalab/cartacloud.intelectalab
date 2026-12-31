<?php

namespace Pos\Application\Caja;

enum AccionDeCaja: string
{
    case DeclararArqueo = 'turno.declarar';
    case CerrarTurno = 'turno.cerrar';
}
