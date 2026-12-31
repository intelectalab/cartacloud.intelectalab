<?php

namespace Pos\Application\Comprobantes;

use Core\Api\Problema;

enum ErrorDeComprobantes: string
{
    case YaEmitido = 'comprobante_ya_emitido';
    case NotaYaEmitida = 'nota_ya_emitida';
    case NoVale = 'comprobante_sin_validez';
    case ConNotas = 'comprobante_con_notas';
    case BajaPedida = 'baja_ya_pedida';
    case BajaVencida = 'baja_fuera_de_plazo';
    case VentaSinCobrar = 'venta_sin_cobrar';
    case VentaSinImporte = 'venta_sin_importe';
    case NoCuadra = 'venta_no_cuadra';
    case SinBoleta = 'venta_sin_boleta';
    case VariasBoletas = 'varias_boletas';
    case YaTieneFactura = 'venta_con_factura';
    case TurnoCerrado = 'turno_cerrado';
    case OtraTasa = 'tasa_distinta';
    case NoSeReintenta = 'envio_sin_reintento';
    case SinCaja = 'local_sin_caja';
    case SunatNoResponde = 'sunat_no_responde';

    /** @param  array<string, mixed>  $adicionales */
    public function problema(array $adicionales = []): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::YaEmitido => ['Esta venta ya tiene comprobante', 'No se emitió otro. Abre el que ya existe.'],
            self::NotaYaEmitida => ['Ya hay una nota igual', 'No se emitió otra. Abre la nota que ya existe.'],
            self::NoVale => ['El comprobante ya no es válido', 'Fue rechazado o dado de baja, así que no se puede cambiar.'],
            self::ConNotas => ['El comprobante tiene una nota de crédito', 'Ya se corrigió con una nota. No hace falta darlo de baja.'],
            self::BajaPedida => ['La baja ya está pedida', 'Espera la respuesta de SUNAT para continuar.'],
            self::BajaVencida => ['Pasó el plazo para darlo de baja', 'Emite una nota de crédito en su lugar.'],
            self::VentaSinCobrar => ['La venta no está cobrada', 'Solo se emite el comprobante de una venta cobrada y sin anular.'],
            self::VentaSinImporte => ['La venta no tiene importe', 'Todo fue cortesía, así que no hay nada por emitir desde aquí.'],
            self::NoCuadra => ['Los platos no suman el total de la venta', 'No se emitió nada para no declarar un importe distinto. Avisa a soporte.'],
            self::SinBoleta => ['Esta venta no tiene una boleta por cambiar', 'Revisa que tenga una boleta válida y sin nota de crédito.'],
            self::VariasBoletas => ['Esta venta tiene varias boletas', 'Abre la boleta que quieres cambiar y hazlo desde ahí.'],
            self::YaTieneFactura => ['Esta venta ya tiene factura', 'No se emitió otra. Abre la factura que ya existe.'],
            self::TurnoCerrado => ['El turno de esta venta ya cerró', 'La boleta solo se cambia a factura dentro de su turno. Consulta con tu contador.'],
            self::OtraTasa => ['El impuesto cambió desde la venta', 'La factura saldría con otra tasa de IGV. Consulta con tu contador antes de cambiarla.'],
            self::NoSeReintenta => ['Este comprobante no se vuelve a enviar', 'SUNAT ya respondió. Si lo rechazó, emite uno nuevo desde la venta.'],
            self::SinCaja => ['El local no tiene caja', 'Crea una caja en Configuración para poder emitir.'],
            self::SunatNoResponde => ['SUNAT no responde', 'No se guardó nada porque no se pudo probar la clave SOL. Vuelve a intentarlo en unos minutos.'],
        };

        return new Problema($this, $this === self::SunatNoResponde ? 503 : 409, $titulo, $detalle, adicionales: $adicionales);
    }
}
