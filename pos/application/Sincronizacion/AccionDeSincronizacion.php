<?php

namespace Pos\Application\Sincronizacion;

enum AccionDeSincronizacion: string
{
    case AbrirTurno = 'turno.abrir';
    case CerrarTurno = 'turno.cerrar';
    case MoverCaja = 'caja.mover';
    case AnularVenta = 'venta.anular';
    case AnularItem = 'item.anular';
    case EmitirNota = 'comprobante.emitir_nota';
    case Marcar = 'marcacion.marcar';
    case Entrar = 'pos.entrar';
    case Salir = 'pos.salir';
    case FallarPin = 'pos.fallar_pin';
    case QuitarItem = 'pos.quitar_item';
    case UnirMesas = 'pos.unir_mesas';
    case DividirCuenta = 'pos.dividir_cuenta';
    case TransferirCuenta = 'pos.transferir_cuenta';
    case ImprimirPrecuenta = 'pos.imprimir_precuenta';
    case Reimprimir = 'pos.reimprimir';
    case AbrirCajon = 'pos.abrir_cajon';

    /** @return list<string> */
    public static function delEquipo(): array
    {
        return array_values(array_filter(array_column(self::cases(), 'value'), fn (string $accion): bool => str_starts_with($accion, 'pos.')));
    }
}
