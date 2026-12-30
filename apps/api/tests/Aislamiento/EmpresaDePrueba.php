<?php

namespace Tests\Aislamiento;

final readonly class EmpresaDePrueba
{
    public function __construct(
        public int $id,
        public int $localId,
        public int $ambienteId,
        public int $mesaId,
        public int $cajaId,
        public string $ventaId,
    ) {}
}
