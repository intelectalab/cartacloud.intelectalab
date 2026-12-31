<?php

namespace Pos\Application\Clientes;

use Core\Api\Problema;

enum ErrorDeClientes: string
{
    case Anonimizado = 'cliente_anonimizado';
    case EventoConfirmado = 'evento_confirmado';
    case SinConsentimiento = 'sin_consentimiento';
    case TarjetaConsumida = 'tarjeta_consumida';
    case TarjetaNoDisponible = 'tarjeta_no_disponible';
    case SaldoInsuficiente = 'saldo_insuficiente';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::Anonimizado => ['Datos eliminados', 'Los datos de esta persona se eliminaron a su pedido. Crea una ficha nueva si vuelve.'],
            self::EventoConfirmado => ['Tiene un evento confirmado', 'Cierra o cancela su evento antes de eliminar sus datos.'],
            self::SinConsentimiento => ['No hay un permiso que retirar', 'Esta persona no ha dado ese permiso.'],
            self::TarjetaConsumida => ['La tarjeta ya se usó', 'Solo se anula una tarjeta que conserva todo su saldo.'],
            self::TarjetaNoDisponible => ['La tarjeta no se puede usar', 'Está vencida, anulada o no existe. Revisa el código o cobra con otra forma de pago.'],
            self::SaldoInsuficiente => ['Saldo insuficiente', 'La tarjeta no alcanza para ese importe. Cobra una parte con otra forma de pago.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
