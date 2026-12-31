<?php

declare(strict_types=1);

namespace Pos\Domain\Clientes;

enum Documento: string
{
    case Dni = '1';
    case CarnetDeExtranjeria = '4';
    case Ruc = '6';
    case Pasaporte = '7';

    public function acepta(string $numero): bool
    {
        return preg_match(match ($this) {
            self::Dni => '/^\d{8}\z/',
            self::Ruc => '/^[12]\d{10}\z/',
            self::CarnetDeExtranjeria, self::Pasaporte => '/^[A-Z0-9]{6,12}\z/',
        }, $numero) === 1;
    }

    public function formato(): string
    {
        return match ($this) {
            self::Dni => 'El DNI tiene 8 cifras.',
            self::Ruc => 'El RUC tiene 11 cifras y empieza con 1 o 2.',
            self::CarnetDeExtranjeria, self::Pasaporte => 'Usa de 6 a 12 letras mayúsculas o cifras.',
        };
    }
}
