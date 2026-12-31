<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

enum TipoDeAnomalia: string
{
    case VentaBaja = 'venta_baja';
    case VentaAlta = 'venta_alta';
    case TicketBajo = 'ticket_bajo';
    case TicketAlto = 'ticket_alto';
    case AnulacionesAltas = 'anulaciones_altas';

    public function severidad(): string
    {
        return $this === self::VentaAlta || $this === self::TicketAlto ? 'info' : 'alerta';
    }
}
