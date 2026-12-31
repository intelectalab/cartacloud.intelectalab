<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

final readonly class CeldaDeCsv
{
    public static function escribir(mixed $valor): string
    {
        if (is_bool($valor)) {
            return $valor ? 'si' : 'no';
        }
        $texto = is_scalar($valor) ? (string) $valor : '';

        return preg_match('/^\s*[=@]|^[\t\r\n]|^\s*[+-](?!\d+(\.\d+)?$)/', $texto) === 1 ? "'$texto" : $texto;
    }
}
