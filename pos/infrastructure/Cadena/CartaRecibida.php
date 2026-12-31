<?php

namespace Pos\Infrastructure\Cadena;

final readonly class CartaRecibida
{
    /**
     * @param  array<string, mixed>  $contenido
     * @param  array<int, array{tipo: string, precio_cent: int|null}>  $excepciones
     */
    public function __construct(
        public int $numero,
        public string $publicadaEn,
        public array $contenido,
        public array $excepciones,
    ) {}
}
