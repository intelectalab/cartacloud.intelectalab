<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

enum MomentoDeLista: string
{
    case Apertura = 'apertura';
    case Cierre = 'cierre';
    case Auditoria = 'auditoria';
    case Otro = 'otro';

    public function esDiaria(): bool
    {
        return $this === self::Apertura || $this === self::Cierre;
    }

    public function admiteObligatoriosSinCumplir(): bool
    {
        return $this === self::Auditoria;
    }
}
