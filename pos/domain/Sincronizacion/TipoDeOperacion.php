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
    case EmitirNotaDeCredito = 'nota_credito.emitir';
    case AnotarEnBitacora = 'bitacora.local';
    case CambiarAgotado = 'agotado.cambiar';
    case Marcar = 'marcacion.registrar';
    case RegistrarCliente = 'cliente.registrar';
    case RegistrarMerma = 'merma.servicio';
    case EnviarComanda = 'comanda.enviar';

    public function exigeCaja(): bool
    {
        return match ($this) {
            self::AbrirTurno, self::CerrarTurno, self::MoverCaja, self::RegistrarVenta, self::AnularVenta, self::EmitirComprobante, self::EmitirNotaDeCredito => true,
            default => false,
        };
    }
}
