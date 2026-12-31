<?php

namespace Core\Sunat\Envio;

use LogicException;

final readonly class ClaveSol
{
    public function __construct(public string $ruc, public string $usuario, #[\SensitiveParameter] private string $clave) {}

    public function revelar(): string
    {
        return $this->clave;
    }

    public function usuarioCompleto(): string
    {
        return $this->ruc.$this->usuario;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['usuario' => $this->usuario, 'clave' => 'oculta'];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('La clave SOL no se guarda fuera de la base.');
    }
}
