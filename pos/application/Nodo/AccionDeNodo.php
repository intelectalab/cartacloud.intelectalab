<?php

namespace Pos\Application\Nodo;

enum AccionDeNodo: string
{
    case CrearEnlace = 'nodo.crear_enlace';
    case Registrar = 'nodo.registrar';
    case Retirar = 'nodo.retirar';
    case ProbarImpresora = 'nodo.probar_impresora';
}
