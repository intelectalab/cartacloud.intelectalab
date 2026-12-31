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
        public ?int $usuarioId = null,
        public ?int $rolId = null,
        public ?int $categoriaId = null,
        public ?int $productoId = null,
        public ?int $areaId = null,
        public ?int $grupoId = null,
        public ?int $listaId = null,
        public ?int $impresoraId = null,
        public ?string $turnoId = null,
        public ?int $propinaId = null,
        public ?int $recargoId = null,
        public ?int $clienteId = null,
        public ?int $cotizacionId = null,
        public ?int $tarjetaId = null,
        public ?int $insumoId = null,
        public ?int $proveedorId = null,
        public ?int $recepcionId = null,
        public ?int $conteoId = null,
    ) {}

    public function con(int|string ...$ids): self
    {
        return new self(...[...get_object_vars($this), ...$ids]);
    }
}
