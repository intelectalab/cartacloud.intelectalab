<?php

namespace Violaciones\IA;

use Pos\Infrastructure\IA\Proveedor;

final class LlamaAlProveedor
{
    public function __construct(public Proveedor $proveedor) {}
}
