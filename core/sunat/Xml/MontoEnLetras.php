<?php

namespace Core\Sunat\Xml;

final class MontoEnLetras
{
    private const array HASTA_VEINTINUEVE = [
        '', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE',
        'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE', 'VEINTIÚN', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO',
        'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE',
    ];

    private const array DECENAS = [3 => 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    private const array CENTENAS = [
        1 => 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS',
    ];

    public static function deCentimos(int $centimos): string
    {
        $soles = intdiv($centimos, 100);
        $letras = $soles === 0 ? 'CERO' : preg_replace(['/VEINTIÚN\z/', '/UN\z/'], ['VEINTIUNO', 'UNO'], self::entero($soles));

        return sprintf('SON %s CON %02d/100 SOLES', $letras, $centimos % 100);
    }

    private static function entero(int $numero): string
    {
        $millones = intdiv($numero, 1_000_000);
        $miles = intdiv($numero % 1_000_000, 1000);

        return implode(' ', array_filter([
            match (true) {
                $millones === 0 => '',
                $millones === 1 => 'UN MILLÓN',
                default => self::entero($millones).' MILLONES',
            },
            match ($miles) {
                0 => '',
                1 => 'MIL',
                default => self::hastaMil($miles).' MIL',
            },
            self::hastaMil($numero % 1000),
        ]));
    }

    private static function hastaMil(int $numero): string
    {
        if ($numero === 100) {
            return 'CIEN';
        }
        $resto = $numero % 100;
        $menor = $resto < 30
            ? self::HASTA_VEINTINUEVE[$resto]
            : self::DECENAS[intdiv($resto, 10)].($resto % 10 === 0 ? '' : ' Y '.self::HASTA_VEINTINUEVE[$resto % 10]);

        return trim((self::CENTENAS[intdiv($numero, 100)] ?? '').' '.$menor);
    }
}
