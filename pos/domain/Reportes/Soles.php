<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

final readonly class Soles
{
    public static function escribir(int $centimos): string
    {
        return sprintf('%sS/ %s.%02d', $centimos < 0 ? '-' : '', number_format(intdiv(abs($centimos), 100)), abs($centimos) % 100);
    }
}
