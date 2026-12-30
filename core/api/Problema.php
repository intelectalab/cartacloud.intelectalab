<?php

namespace Core\Api;

use BackedEnum;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;

final class Problema extends RuntimeException implements Responsable
{
    private const array CAMPOS_DEL_FORMATO = ['type', 'title', 'status', 'codigo', 'detalle', 'campos'];

    /** @var array<string, string> */
    private array $cabeceras = [];

    /**
     * @param  array<string, string>  $campos
     * @param  array<string, mixed>  $adicionales
     */
    public function __construct(
        public readonly BackedEnum $codigo,
        public readonly int $estado,
        public readonly string $titulo,
        public readonly string $detalle,
        public readonly array $campos = [],
        public readonly array $adicionales = [],
    ) {
        $repetidos = array_intersect(self::CAMPOS_DEL_FORMATO, array_keys($adicionales));
        if ($repetidos !== []) {
            throw new InvalidArgumentException('Los datos adicionales no pueden llamarse: '.implode(', ', $repetidos));
        }

        parent::__construct((string) $codigo->value);
    }

    /**
     * @param  array<string, string>  $campos
     * @param  array<string, mixed>  $adicionales
     */
    public static function de(CodigoDeError $codigo, array $campos = [], array $adicionales = []): self
    {
        return new self($codigo, $codigo->estado(), $codigo->titulo(), $codigo->detalle(), $campos, $adicionales);
    }

    /** @param  array<string, string>  $cabeceras */
    public function conCabeceras(array $cabeceras): self
    {
        $this->cabeceras = $cabeceras;

        return $this;
    }

    public function toResponse($request): JsonResponse
    {
        $contenido = [
            'type' => "urn:cartacloud:error:{$this->codigo->value}",
            'title' => $this->titulo,
            'status' => $this->estado,
            'codigo' => $this->codigo->value,
            'detalle' => $this->detalle,
            ...($this->campos === [] ? [] : ['campos' => $this->campos]),
            ...$this->adicionales,
        ];

        return new JsonResponse($contenido, $this->estado, [...$this->cabeceras, 'Content-Type' => 'application/problem+json']);
    }
}
