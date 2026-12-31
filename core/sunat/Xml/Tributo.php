<?php

namespace Core\Sunat\Xml;

enum Tributo: string
{
    case Igv = '1000';
    case Icbper = '7152';
    case Exonerado = '9997';
    case Inafecto = '9998';

    public static function de(string $afectacion): self
    {
        return match ($afectacion) {
            '20' => self::Exonerado,
            '30' => self::Inafecto,
            default => self::Igv,
        };
    }

    public function nombre(): string
    {
        return match ($this) {
            self::Igv => 'IGV',
            self::Icbper => 'ICBPER',
            self::Exonerado => 'EXO',
            self::Inafecto => 'INA',
        };
    }

    public function codigoInternacional(): string
    {
        return match ($this) {
            self::Igv, self::Exonerado => 'VAT',
            self::Icbper => 'OTH',
            self::Inafecto => 'FRE',
        };
    }
}
