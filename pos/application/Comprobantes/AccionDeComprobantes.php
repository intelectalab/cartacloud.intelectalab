<?php

namespace Pos\Application\Comprobantes;

enum AccionDeComprobantes: string
{
    case Emitir = 'comprobante.emitir';
    case EmitirNota = 'comprobante.emitir_nota';
    case CambiarAFactura = 'comprobante.cambiar_a_factura';
    case PedirBaja = 'comprobante.pedir_baja';
    case Reintentar = 'comprobante.reintentar';
    case GuardarCredencial = 'sunat.guardar_credencial';
    case RetirarCredencial = 'sunat.retirar_credencial';
}
