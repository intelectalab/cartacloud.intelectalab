<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

enum ReglaDeReparto: string
{
    case Horas = 'horas';
    case PartesIguales = 'partes_iguales';
    case HorasPonderadas = 'horas_ponderadas';
}
