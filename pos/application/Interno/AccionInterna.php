<?php

namespace Pos\Application\Interno;

enum AccionInterna: string
{
    case GuardarClaveDeIa = 'ia.guardar_clave';
    case CambiarTopeDeIa = 'ia.cambiar_tope';
    case AgregarFeriado = 'feriado.agregar';
    case EditarFeriado = 'feriado.editar';
    case RetirarFeriado = 'feriado.retirar';
    case AtenderAlerta = 'alerta.atender';
    case ConectarCorreo = 'correo.conectar';
    case ApagarCorreo = 'correo.apagar';
    case DescargarInteresados = 'interesado.descargar';
}
