<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum TipoDeMovimientoDeStock: string
{
    case Venta = 'venta';
    case Compra = 'compra';
    case Merma = 'merma';
    case AjusteDeConteo = 'ajuste_conteo';
    case ProduccionEntrada = 'produccion_entrada';
    case ProduccionSalida = 'produccion_salida';
    case TrasladoEntrada = 'traslado_entrada';
    case TrasladoSalida = 'traslado_salida';
    case Evento = 'evento';

    public function recalculaElCosto(): bool
    {
        return match ($this) {
            self::Compra, self::ProduccionEntrada, self::TrasladoEntrada => true,
            default => false,
        };
    }
}
