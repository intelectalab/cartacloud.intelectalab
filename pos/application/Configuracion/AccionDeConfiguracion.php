<?php

namespace Pos\Application\Configuracion;

enum AccionDeConfiguracion: string
{
    case Crear = 'configuracion.crear';
    case Editar = 'configuracion.editar';
    case Archivar = 'configuracion.archivar';
    case Reactivar = 'configuracion.reactivar';
    case RegistrarRegimen = 'configuracion.registrar_regimen';
    case Personalizar = 'personalizacion.editar';
}
