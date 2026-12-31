<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

enum TipoDeOperacion: string
{
    case RegistrarAutorizacion = 'autorizacion.registrar';
    case AbrirTurno = 'turno.abrir';
    case CerrarTurno = 'turno.cerrar';
    case MoverCaja = 'caja.movimiento';
    case RegistrarVenta = 'venta.registrar';
    case AnularVenta = 'venta.anular';
    case AnularItem = 'item.anular';
    case EmitirComprobante = 'comprobante.emitir';
    case AnotarEnBitacora = 'bitacora.local';
}
