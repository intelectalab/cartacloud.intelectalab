<?php

namespace Pos\Application\Eventos;

enum AccionDeEventos: string
{
    case Crear = 'cotizacion.crear';
    case Editar = 'cotizacion.editar';
    case CambiarEstado = 'cotizacion.cambiar_estado';
    case RegistrarAdelanto = 'cotizacion.registrar_adelanto';
    case AnularAdelanto = 'cotizacion.anular_adelanto';
}
