<?php

namespace Pos\Application\Configuracion;

use Core\Api\Problema;

enum ErrorDeConfiguracion: string
{
    case UltimoLocal = 'ultimo_local';
    case LocalEnUso = 'local_en_uso';
    case CajaEnUso = 'caja_en_uso';
    case AmbienteEnUso = 'ambiente_en_uso';
    case MesaEnUso = 'mesa_en_uso';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::UltimoLocal => ['Es tu único local', 'Tu empresa necesita al menos un local activo. Crea otro antes de archivar este.'],
            self::LocalEnUso => ['Local en uso', 'Tiene un turno de caja o una cuenta abierta. Ciérralos antes de archivarlo.'],
            self::CajaEnUso => ['Caja en uso', 'Tiene un ambiente, un equipo o un turno abierto. Libérala antes de archivarla.'],
            self::AmbienteEnUso => ['Ambiente en uso', 'Tiene mesas activas. Archívalas o muévelas a otro ambiente antes.'],
            self::MesaEnUso => ['Mesa en uso', 'Tiene una cuenta abierta. Ciérrala antes de archivar la mesa.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
