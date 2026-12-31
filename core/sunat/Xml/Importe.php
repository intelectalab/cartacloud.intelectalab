<?php

namespace Core\Sunat\Xml;

final class Importe
{
    private const int DECIMALES_UNITARIOS = 10;

    public static function enSoles(int $centimos): string
    {
        return sprintf('%d.%02d', intdiv($centimos, 100), $centimos % 100);
    }

    public static function tasa(int $puntosBasicos): string
    {
        return self::enSoles($puntosBasicos);
    }

    public static function cantidad(int $milesimas): string
    {
        return $milesimas % 1000 === 0 ? (string) intdiv($milesimas, 1000) : sprintf('%d.%03d', intdiv($milesimas, 1000), $milesimas % 1000);
    }

    public static function unitario(int $centimos, int $milesimas): string
    {
        return bcround(bcdiv((string) $centimos.'0', (string) $milesimas, self::DECIMALES_UNITARIOS + 2), self::DECIMALES_UNITARIOS);
    }
}
