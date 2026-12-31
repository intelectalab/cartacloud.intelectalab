<?php

namespace Pos\Domain\IA;

final readonly class EsquemaEstricto
{
    private const array PALABRAS = ['type', 'properties', 'required', 'additionalProperties', 'items', 'enum', 'description', 'title'];

    private const array TIPOS = ['object', 'array', 'string', 'integer', 'number', 'boolean', 'null'];

    /** @param  array<string, mixed>  $definicion */
    public function __construct(public array $definicion)
    {
        if (($definicion['type'] ?? null) !== 'object') {
            throw new EsquemaInvalido('La respuesta debe ser un objeto.');
        }
        self::comprobar($definicion);
    }

    public function cumple(mixed $valor): bool
    {
        return self::valida($this->definicion, $valor);
    }

    public function ocultarCon(Anonimizador $anonimizador): self
    {
        return new self(self::ocultar($this->definicion, $anonimizador));
    }

    /**
     * @param  array<string, mixed>  $esquema
     * @return array<string, mixed>
     */
    private static function ocultar(array $esquema, Anonimizador $anonimizador): array
    {
        $ocultarTexto = fn (mixed $valor): mixed => is_string($valor) ? $anonimizador->ocultar($valor) : $valor;
        foreach ($esquema as $palabra => $valor) {
            $esquema[$palabra] = match ($palabra) {
                'properties' => array_map(fn (array $interno): array => self::ocultar($interno, $anonimizador), (array) $valor),
                'items' => self::ocultar((array) $valor, $anonimizador),
                'enum' => array_map($ocultarTexto, (array) $valor),
                'description', 'title' => $ocultarTexto($valor),
                default => $valor,
            };
        }

        return $esquema;
    }

    /** @param  array<array-key, mixed>  $esquema */
    private static function comprobar(array $esquema): void
    {
        $tipos = (array) ($esquema['type'] ?? []);
        if ($tipos === [] || array_diff($tipos, self::TIPOS) !== [] || array_diff(array_keys($esquema), self::PALABRAS) !== []) {
            throw new EsquemaInvalido('El esquema usa un tipo o una regla que no se comprueba.');
        }
        if (in_array('object', $tipos, true)) {
            $propiedades = $esquema['properties'] ?? null;
            $obligatorias = $esquema['required'] ?? null;
            if (! is_array($propiedades) || ! is_array($obligatorias) || ($esquema['additionalProperties'] ?? null) !== false
                || array_diff(array_keys($propiedades), $obligatorias) !== [] || array_diff($obligatorias, array_keys($propiedades)) !== []) {
                throw new EsquemaInvalido('Todo objeto debe ser cerrado y con todos sus campos obligatorios.');
            }
            foreach ($propiedades as $propiedad) {
                self::comprobar((array) $propiedad);
            }
        }
        if (in_array('array', $tipos, true)) {
            self::comprobar((array) ($esquema['items'] ?? []));
        }
    }

    /** @param  array<string, mixed>  $esquema */
    private static function valida(array $esquema, mixed $valor): bool
    {
        return array_any((array) $esquema['type'], fn (string $tipo): bool => self::esDeTipo($tipo, $esquema, $valor))
            && (! isset($esquema['enum']) || in_array($valor, (array) $esquema['enum'], true));
    }

    /** @param  array<string, mixed>  $esquema */
    private static function esDeTipo(string $tipo, array $esquema, mixed $valor): bool
    {
        return match ($tipo) {
            'object' => is_array($valor)
                && array_diff_key($valor, $esquema['properties']) === []
                && array_all($esquema['properties'], fn (array $interno, string $campo): bool => array_key_exists($campo, $valor) && self::valida($interno, $valor[$campo])),
            'array' => is_array($valor) && array_is_list($valor)
                && array_all($valor, fn (mixed $elemento): bool => self::valida($esquema['items'], $elemento)),
            'string' => is_string($valor),
            'integer' => is_int($valor),
            'number' => is_int($valor) || is_float($valor),
            'boolean' => is_bool($valor),
            default => $valor === null,
        };
    }
}
