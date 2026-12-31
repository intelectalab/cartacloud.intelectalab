<?php

namespace Pos\Application\Permisos;

enum AccionDePermisos: string
{
    case CrearRol = 'rol.crear';
    case RenombrarRol = 'rol.renombrar';
    case DarPermiso = 'rol.dar_permiso';
    case RetirarPermiso = 'rol.retirar_permiso';
    case CambiarTopes = 'rol.cambiar_topes';
    case CambiarSeguridadDeRol = 'rol.cambiar_seguridad';
    case ArchivarRol = 'rol.archivar';
    case AsignarRol = 'usuario.asignar_rol';
    case RetirarRol = 'usuario.retirar_rol';
    case DesactivarPersona = 'usuario.desactivar';
    case CrearPersona = 'usuario.crear';
    case EditarPersona = 'usuario.editar';
    case ActivarPersona = 'usuario.activar';
    case CambiarSeguridadDePersona = 'usuario.cambiar_seguridad';
    case PonerPin = 'usuario.poner_pin';
}
