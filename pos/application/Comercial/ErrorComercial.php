<?php

namespace Pos\Application\Comercial;

use Core\Api\Problema;

enum ErrorComercial: string
{
    case PromocionUsada = 'promocion_usada';
    case PromocionSinCupon = 'promocion_sin_cupon';
    case PromocionArchivada = 'promocion_archivada';
    case CuponRepetido = 'cupon_repetido';
    case ComboDentroDeCombo = 'combo_dentro_de_combo';
    case ImpuestosDistintos = 'combo_con_impuestos_distintos';
    case NoEsCombo = 'no_es_combo';
    case ReglaRepetida = 'regla_repetida';
    case SinPrograma = 'sin_programa_de_puntos';
    case PuntosInsuficientes = 'puntos_insuficientes';
    case CartaConErrores = 'carta_con_errores';
    case ArchivoIlegible = 'archivo_ilegible';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::PromocionUsada => ['La promoción ya se usó', 'Ya hay ventas con esta promoción y su descuento no puede cambiar. Archívala y crea otra.'],
            self::PromocionSinCupon => ['Esta promoción no usa cupones', 'Se aplica sola al vender. Crea una promoción con cupón para repartir códigos.'],
            self::PromocionArchivada => ['La promoción está archivada', 'Reactívala antes de crear cupones.'],
            self::CuponRepetido => ['Ese código ya existe', 'Escribe otro código para el cupón.'],
            self::ComboDentroDeCombo => ['Un combo no lleva otro combo', 'Elige platos sueltos para armar el combo.'],
            self::ImpuestosDistintos => ['Los platos tienen impuestos distintos', 'Todos los platos de un combo deben tener el mismo tipo de IGV, porque el combo va en una sola línea del comprobante.'],
            self::NoEsCombo => ['Este plato no es un combo', 'Abre un combo para cambiar lo que incluye.'],
            self::ReglaRepetida => ['Esa sugerencia ya existe', 'Ya sugieres ese plato junto al otro. Edita la que tienes.'],
            self::SinPrograma => ['El programa de puntos está apagado', 'Enciéndelo antes de mover puntos.'],
            self::PuntosInsuficientes => ['Faltan puntos', 'El cliente no tiene tantos puntos. Quita menos.'],
            self::CartaConErrores => ['No se guardó nada', 'Tu archivo tiene errores. Corrígelos y vuelve a subirlo.'],
            self::ArchivoIlegible => ['No pudimos leer el archivo', 'Sube el libro de Excel (.xlsx) de la plantilla, de 2 MB como máximo.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
