<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum ModoDeDescarga: string
{
    case PorReceta = 'receta';
    case PorConteo = 'conteo';
    case Ninguna = 'ninguna';
}
