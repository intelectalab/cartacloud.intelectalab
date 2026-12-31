<?php

namespace Pos\Application\Personal;

enum AccionDePersonal: string
{
    case PonerCosto = 'personal.poner_costo';
    case ProgramarTurno = 'turno_personal.programar';
    case CambiarTurno = 'turno_personal.cambiar';
    case AnularTurno = 'turno_personal.anular';
    case RegistrarMarca = 'marcacion.registrar';
    case CorregirMarca = 'marcacion.corregir';
    case AnularMarca = 'marcacion.anular';
    case Liquidar = 'liquidacion.cerrar';
}
