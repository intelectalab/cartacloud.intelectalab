<?php

namespace Pos\Infrastructure\IA;

final readonly class Clave
{
    private string $valor;

    public function __construct(#[\SensitiveParameter] string $valor)
    {
        if (preg_match('/\A[\x21-\x7E]{20,500}\z/', $valor) !== 1) {
            throw new ClaveMalEscrita('La clave no parece completa.');
        }
        $this->valor = $valor;
    }

    public function revelar(): string
    {
        return $this->valor;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['valor' => 'oculta'];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new ClaveMalEscrita('La clave no se guarda fuera de la base.');
    }
}
