<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

enum Alcance: string
{
    case Local = 'local';
    case Empresa = 'empresa';
    case Ambos = 'ambos';
}
