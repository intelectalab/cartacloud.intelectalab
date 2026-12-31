<?php

namespace Pos\Application\Comercial;

final readonly class CartaLeida
{
    /**
     * @param  list<array{fila: int, categoria: string, nombre: string, variante_de: string|null, descripcion: string|null, precio_cent: int, afectacion_igv: string, area_id: int|null, tanda: string|null, grupos: list<string>}>  $platos
     * @param  list<array{nombre: string, minimo: int, maximo: int, opciones: list<array{nombre: string, precio_cent: int}>}>  $grupos
     * @param  list<string>  $categoriasNuevas
     * @param  list<array{hoja: string, fila: int|null, columna: string|null, mensaje: string}>  $errores
     */
    public function __construct(public array $platos, public array $grupos, public array $categoriasNuevas, public array $errores) {}

    /** @return array{platos: int, categorias: int, grupos: int, errores: list<array{hoja: string, fila: int|null, columna: string|null, mensaje: string}>} */
    public function resumen(): array
    {
        return ['platos' => count($this->platos), 'categorias' => count($this->categoriasNuevas), 'grupos' => count($this->grupos), 'errores' => $this->errores];
    }
}
