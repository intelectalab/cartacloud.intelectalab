<?php

namespace Pos\Application\Carta;

use Core\Api\Problema;

enum ErrorDeCarta: string
{
    case CategoriaEnUso = 'categoria_en_uso';
    case AreaEnUso = 'area_en_uso';
    case TieneVariantes = 'tiene_variantes';
    case EstaEnCombo = 'esta_en_combo';
    case GrupoEnUso = 'grupo_en_uso';
    case FaltanOpciones = 'faltan_opciones';
    case PrecioVigente = 'precio_vigente';
    case EstaArchivado = 'esta_archivado';
    case ListaRepetida = 'lista_repetida';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::CategoriaEnUso => ['Categoría en uso', 'Hay platos en esta categoría. Muévelos o archívalos antes.'],
            self::AreaEnUso => ['Área en uso', 'Hay platos que se preparan en esta área. Cámbialos de área antes de archivarla.'],
            self::TieneVariantes => ['Tiene variantes', 'Este plato tiene variantes activas. Archívalas antes.'],
            self::EstaEnCombo => ['Está en un combo', 'Hay combos activos que llevan este plato. Quítalo de ellos antes de archivarlo.'],
            self::GrupoEnUso => ['Grupo en uso', 'Hay platos que usan este grupo. Quítalo de ellos antes de archivarlo.'],
            self::FaltanOpciones => ['Faltan opciones', 'El grupo se quedaría con menos opciones que su mínimo. Agrega otra o baja el mínimo.'],
            self::PrecioVigente => ['El precio ya empezó', 'Solo puedes anular un precio que todavía no empieza. Crea uno nuevo para reemplazarlo.'],
            self::EstaArchivado => ['Está archivado', 'Uno de los datos elegidos está archivado. Reactívalo o elige otro.'],
            self::ListaRepetida => ['Ya existe esa lista', 'Ya hay una lista para ese local y ese tipo de venta. Cambia los precios en ella.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
