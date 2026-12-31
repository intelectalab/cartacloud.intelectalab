<?php

namespace Pos\Application\Permisos;

use Core\Api\Problema;

enum ErrorDePermisos: string
{
    case RolDeFabrica = 'rol_de_fabrica';
    case RolEnUso = 'rol_en_uso';
    case RolArchivado = 'rol_archivado';
    case PermisosPropios = 'permisos_propios';
    case PersonaDesactivada = 'persona_desactivada';
    case UltimoDueno = 'ultimo_dueno';
    case YaTieneRol = 'ya_tiene_rol';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::RolDeFabrica => ['Rol de fábrica', 'De los roles de fábrica solo puedes cambiar los topes. Crea una copia y edítala.'],
            self::RolEnUso => ['Rol en uso', 'Hay personas con este rol. Asígnales otro antes de archivarlo.'],
            self::RolArchivado => ['Rol archivado', 'Este rol está archivado. Elige otro.'],
            self::PermisosPropios => ['Son tus propios permisos', 'No puedes cambiar tu propio acceso. Pídeselo a otra persona con ese permiso.'],
            self::PersonaDesactivada => ['Persona desactivada', 'Esta persona está desactivada. Actívala antes de darle un rol.'],
            self::UltimoDueno => ['Es el único dueño', 'La empresa necesita al menos un dueño activo. Nombra a otro antes de continuar.'],
            self::YaTieneRol => ['Ya tiene un rol ahí', 'Esta persona ya tiene un rol en ese lugar. Retíraselo antes de darle otro.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
