<?php

namespace Pos\Infrastructure\Exportacion;

use Pos\Domain\Reportes\TipoDeDato;

final readonly class Columna
{
    /** @param  array<string, string>  $nombres */
    public function __construct(
        public string $titulo,
        public string $campo,
        public TipoDeDato $tipo = TipoDeDato::Texto,
        public array $nombres = [],
    ) {}

    /** @param  array<string, mixed>  $fila */
    public function valor(array $fila): int|string|null
    {
        $valor = $fila[$this->campo] ?? null;

        return match (true) {
            is_bool($valor) => $valor ? 'Sí' : 'No',
            is_string($valor) => $this->nombres[$valor] ?? $valor,
            is_int($valor) => $valor,
            default => null,
        };
    }
}
