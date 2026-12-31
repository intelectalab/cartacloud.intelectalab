<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum MotivoDeCosteoInvalido: string
{
    case FactorInvalido = 'factor_invalido';
    case CantidadInvalida = 'cantidad_invalida';
    case ImporteNegativo = 'importe_negativo';
    case RendimientoInvalido = 'rendimiento_invalido';
    case SinLineas = 'sin_lineas';
    case PreparacionDentroDePreparacion = 'preparacion_dentro_de_preparacion';
    case CausaRequerida = 'causa_requerida';
    case DetalleRequerido = 'detalle_requerido';
    case AnulacionRequerida = 'anulacion_requerida';
    case UmbralInvalido = 'umbral_invalido';
    case IgvInvalido = 'igv_invalido';
    case ImporteSinUnidades = 'importe_sin_unidades';
}
