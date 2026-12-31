<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

final readonly class ReglaDePromocion
{
    public const array CLAVES = [
        'porcentaje_bp', 'monto_cent', 'lleva', 'paga', 'precio_cent', 'tope_cent', 'minimo_cent',
        'producto_ids', 'categoria_ids', 'canales', 'dias', 'hora_desde', 'hora_hasta',
    ];

    /**
     * @param  list<int>  $productoIds
     * @param  list<int>  $categoriaIds
     * @param  list<string>  $canales
     * @param  list<int>  $dias
     */
    public function __construct(
        public ?int $porcentajeBp,
        public ?int $montoCent,
        public ?int $lleva,
        public ?int $paga,
        public ?int $precioCent,
        public ?int $topeCent,
        public ?int $minimoCent,
        public array $productoIds,
        public array $categoriaIds,
        public array $canales,
        public array $dias,
        public ?string $horaDesde,
        public ?string $horaHasta,
    ) {}

    /** @param  array<string, mixed>  $datos */
    public static function desde(array $datos): self
    {
        return new self(...array_map(fn (string $clave): mixed => $datos[$clave], self::CLAVES));
    }

    public function alcanza(LineaPromocionable $linea): bool
    {
        return ($this->productoIds === [] && $this->categoriaIds === [])
            || in_array($linea->productoId, $this->productoIds, true)
            || in_array($linea->categoriaId, $this->categoriaIds, true);
    }
}
