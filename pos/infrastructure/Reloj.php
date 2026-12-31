<?php

namespace Pos\Infrastructure;

use Illuminate\Support\Carbon;

final class Reloj
{
    private const string FORMATO = 'Y-m-d H:i:s.uP';

    public static function ahora(): string
    {
        return Carbon::now('UTC')->format(self::FORMATO);
    }

    public static function en(int $segundos): string
    {
        return Carbon::now('UTC')->addSeconds($segundos)->format(self::FORMATO);
    }
}
