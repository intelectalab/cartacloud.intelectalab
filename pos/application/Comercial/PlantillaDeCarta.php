<?php

namespace Pos\Application\Comercial;

use Pos\Infrastructure\Hojas\EscritorDeExcel;

final class PlantillaDeCarta
{
    public const string PLATOS = 'Platos';

    public const string OPCIONES = 'Opciones';

    public const array COLUMNAS_DE_PLATOS = ['Categoría', 'Plato', 'Variante de', 'Descripción', 'Precio', 'IGV', 'Área', 'Tanda', 'Opciones'];

    public const array COLUMNAS_DE_OPCIONES = ['Grupo', 'Mínimo', 'Máximo', 'Opción', 'Precio adicional'];

    private const array GUIA = [
        ['Columna', 'Qué va'],
        ['Platos · Categoría', 'Obligatoria. Si no existe, se crea.'],
        ['Platos · Plato', 'Obligatorio. No se repite dentro de la misma categoría.'],
        ['Platos · Variante de', 'El nombre del plato principal, si es un tamaño o presentación. El principal va en otra fila o ya está en tu carta.'],
        ['Platos · Precio', 'Obligatorio. En soles y con impuestos. Va a la lista de precios general.'],
        ['Platos · IGV', 'Gravado, Exonerado o Inafecto. Vacío es Gravado.'],
        ['Platos · Área', 'Dónde se prepara. Debe existir en Configuración. Si dos locales tienen la misma, escribe Local: Área.'],
        ['Platos · Tanda', 'Entrada, Fondo, Postre o Bebida.'],
        ['Platos · Opciones', 'Los grupos de opciones del plato, separados por punto y coma.'],
        ['Opciones · Grupo', 'Obligatorio. Repite el nombre en cada fila de sus opciones.'],
        ['Opciones · Mínimo y Máximo', 'Cuántas opciones se eligen. Un mínimo de 1 obliga a elegir. Van en la primera fila del grupo.'],
        ['Opciones · Precio adicional', 'En soles. Vacío no suma nada.'],
    ];

    public static function crear(): string
    {
        return EscritorDeExcel::crear([
            self::PLATOS => ['anchos' => [20, 30, 24, 36, 12, 14, 20, 14, 28], 'filas' => [self::COLUMNAS_DE_PLATOS]],
            self::OPCIONES => ['anchos' => [24, 10, 10, 28, 18], 'filas' => [self::COLUMNAS_DE_OPCIONES]],
            'Cómo llenarla' => ['anchos' => [32, 100], 'filas' => self::GUIA],
        ]);
    }
}
