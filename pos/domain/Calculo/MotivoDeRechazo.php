<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

enum MotivoDeRechazo: string
{
    case CantidadInvalida = 'cantidad_invalida';
    case ImporteNegativo = 'importe_negativo';
    case DescuentoExcedeImporte = 'descuento_excede_importe';
    case TasaInvalida = 'tasa_invalida';
    case AfectacionDesconocida = 'afectacion_desconocida';
    case SinLineas = 'sin_lineas';
    case PartesInvalidas = 'partes_invalidas';
    case FueraDeRango = 'fuera_de_rango';
    case PromocionInvalida = 'promocion_invalida';
    case PuntosInvalidos = 'puntos_invalidos';
}
