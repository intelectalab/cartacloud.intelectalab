<?php

namespace Pos\Application\Costeo;

use Core\Api\Problema;

enum ErrorDeCosteo: string
{
    case UnidadEnUso = 'unidad_en_uso';
    case InsumoEnUso = 'insumo_en_uso';
    case NoEsPreparacion = 'no_es_preparacion';
    case PreparacionSinReceta = 'preparacion_sin_receta';
    case ConteoEnCurso = 'conteo_en_curso';
    case ConteoDeclarado = 'conteo_declarado';
    case ConteoSinDeclarar = 'conteo_sin_declarar';
    case ConteoCerrado = 'conteo_cerrado';
    case OrdenConRecepciones = 'orden_con_recepciones';
    case OrdenTerminada = 'orden_terminada';
    case OrdenDeOtroProveedor = 'orden_de_otro_proveedor';
    case CuentaPagada = 'cuenta_pagada';
    case PagoAnulado = 'pago_ya_anulado';
    case CajaCerrada = 'caja_cerrada';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::UnidadEnUso => ['Unidad en uso', 'Este insumo ya tiene movimientos y su unidad no puede cambiar. Archívalo y crea otro con la unidad correcta.'],
            self::InsumoEnUso => ['Insumo en uso', 'Hay recetas vigentes que usan este insumo. Quítalo de ellas antes de archivarlo.'],
            self::NoEsPreparacion => ['No es una preparación', 'Solo las preparaciones llevan receta propia. Elige una preparación.'],
            self::PreparacionSinReceta => ['Preparación sin receta', 'Esta preparación no tiene receta. Regístrala antes de producirla.'],
            self::ConteoEnCurso => ['Conteo en curso', 'Ya hay un conteo abierto en este local. Ciérralo antes de empezar otro.'],
            self::ConteoDeclarado => ['Conteo declarado', 'Ya declaraste lo contado y no puede cambiar. Indica las causas y cierra el conteo.'],
            self::ConteoSinDeclarar => ['Conteo sin declarar', 'Declara lo contado antes de cerrar el conteo.'],
            self::ConteoCerrado => ['Conteo cerrado', 'Este conteo ya está cerrado. Abre uno nuevo.'],
            self::OrdenConRecepciones => ['La orden ya no se puede editar', 'Esta orden ya tiene productos recibidos o está terminada. Haz otra orden con lo que falta.'],
            self::OrdenTerminada => ['Orden terminada', 'Esta orden ya está recibida o cancelada. Haz una orden nueva.'],
            self::OrdenDeOtroProveedor => ['La orden es de otro proveedor', 'La compra y la orden deben ser del mismo proveedor y del mismo local.'],
            self::CuentaPagada => ['Compra pagada', 'Esta compra ya está pagada. Actualiza la pantalla.'],
            self::PagoAnulado => ['Pago anulado', 'Este pago ya estaba anulado. Actualiza la pantalla.'],
            self::CajaCerrada => ['La caja está cerrada', 'El turno de esa caja ya se cerró. Usa una caja abierta o registra el movimiento de otra forma.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
