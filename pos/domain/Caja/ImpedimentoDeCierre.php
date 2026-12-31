<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use Pos\Domain\Permisos\Capacidad;

enum ImpedimentoDeCierre: string
{
    case VentasPorCobrar = 'ventas_por_cobrar';
    case ColaPendiente = 'cola_pendiente';
    case FaltanteSinAutorizacion = 'faltante_sin_autorizacion';
    case SegundaDeclaracionSinAutorizacion = 'segunda_declaracion_sin_autorizacion';

    public function permiso(): ?Capacidad
    {
        return match ($this) {
            self::FaltanteSinAutorizacion, self::SegundaDeclaracionSinAutorizacion => Capacidad::TurnoCerrarConFaltante,
            self::VentasPorCobrar, self::ColaPendiente => null,
        };
    }
}
