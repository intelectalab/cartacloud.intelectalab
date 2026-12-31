<?php

namespace Pos\Application\Comercial;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class VentaComercial
{
    /**
     * @param  array<string, array<string, mixed>>  $lineas
     * @param  list<array<string, mixed>>  $promociones
     * @param  array<string, mixed>|null  $canje
     * @param  list<array<string, mixed>>  $sugerencias
     */
    public function __construct(
        public string $canal,
        public ?int $clienteId,
        public array $lineas,
        public array $promociones,
        public ?array $canje,
        public array $sugerencias,
        public int $consumoCent,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function vigentes(): array
    {
        return array_filter($this->lineas, fn (array $linea): bool => ! isset($linea['anulado_en']));
    }

    public function descuentoAutomatico(string $lineaId): int
    {
        return EnteroExacto::sumar($this->descuentoPorPromocion($lineaId), $this->descuentoPorCanje($lineaId));
    }

    public function descuentoPorPromocion(string $lineaId): int
    {
        return EnteroExacto::sumar(...array_map(fn (array $promocion): int => self::deLaLinea($promocion['lineas'], $lineaId), $this->promociones));
    }

    public function descuentoPorCanje(string $lineaId): int
    {
        return self::deLaLinea($this->canje['lineas'] ?? [], $lineaId);
    }

    /** @param  list<array<string, mixed>>  $lineas */
    private static function deLaLinea(array $lineas, string $lineaId): int
    {
        return EnteroExacto::sumar(...array_map(fn (array $linea): int => $linea['linea_id'] === $lineaId ? $linea['descuento_cent'] : 0, $lineas));
    }
}
