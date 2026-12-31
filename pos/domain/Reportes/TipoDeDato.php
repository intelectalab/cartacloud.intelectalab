<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

enum TipoDeDato
{
    case Texto;
    case Entero;
    case Soles;
    case Milesimas;
    case CostoFino;
    case Porcentaje;
    case Horas;
    case Dia;
    case Momento;
    case HoraDelDia;

    public function esNumero(): bool
    {
        return in_array($this, [self::Entero, self::Soles, self::Milesimas, self::CostoFino, self::Porcentaje, self::Horas], true);
    }

    public function divisor(): int
    {
        return match ($this) {
            self::Soles => 100,
            self::Milesimas => 1000,
            self::CostoFino => 100_000,
            self::Porcentaje => 10_000,
            self::Horas => 3600,
            default => 1,
        };
    }
}
