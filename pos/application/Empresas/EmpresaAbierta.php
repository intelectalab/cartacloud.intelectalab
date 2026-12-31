<?php

namespace Pos\Application\Empresas;

final readonly class EmpresaAbierta
{
    public function __construct(public int $id, #[\SensitiveParameter] public string $direccion) {}
}
