<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum Cuadrante: string
{
    case Estrella = 'estrella';
    case CaballoDeBatalla = 'caballo_de_batalla';
    case Rompecabezas = 'rompecabezas';
    case Perro = 'perro';

    public static function segun(bool $popular, bool $contribuye): self
    {
        return match (true) {
            $popular && $contribuye => self::Estrella,
            $popular => self::CaballoDeBatalla,
            $contribuye => self::Rompecabezas,
            default => self::Perro,
        };
    }
}
