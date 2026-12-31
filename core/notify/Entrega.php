<?php

namespace Core\Notify;

final readonly class Entrega
{
    private function __construct(public ?MotivoDeFallo $motivo, public ?string $idDelProveedor) {}

    public static function aceptada(?string $idDelProveedor): self
    {
        return new self(null, $idDelProveedor);
    }

    public static function fallida(MotivoDeFallo $motivo): self
    {
        return new self($motivo, null);
    }
}
