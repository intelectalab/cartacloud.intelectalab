<?php

namespace Pos\Application\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Pos\Domain\Costeo\ModoDeDescarga;
use Pos\Domain\Costeo\UnidadDeCompra;

final readonly class DatosDeInsumo
{
    public function __construct(
        public string $nombre,
        public string $unidadCompra,
        public string $unidadConsumo,
        public int $factorConversion,
        public ModoDeDescarga $modoDescarga,
        public bool $esPreparacion = false,
        public ?int $stockMinimoMil = null,
    ) {}

    /** @return array<string, mixed> */
    public function columnas(): array
    {
        $textos = array_map(trim(...), [
            'nombre' => $this->nombre, 'unidad_compra' => $this->unidadCompra, 'unidad_consumo' => $this->unidadConsumo,
        ]);
        $vacios = array_filter($textos, fn (string $texto): bool => $texto === '');
        $campos = array_map(fn (): string => 'Completa este dato.', $vacios);
        if (($this->stockMinimoMil ?? 0) < 0) {
            $campos['stock_minimo_mil'] = 'El stock mínimo no puede ser negativo.';
        }
        if ($campos !== []) {
            throw Problema::de(CodigoDeError::DatosInvalidos, $campos);
        }

        return [
            ...$textos,
            'factor_conversion' => new UnidadDeCompra($this->factorConversion)->factorConversion,
            'modo_descarga' => $this->modoDescarga->value,
            'es_preparacion' => $this->esPreparacion,
            'stock_minimo_mil' => $this->stockMinimoMil,
        ];
    }
}
