<?php

namespace Pos\Application\Canales;

use Core\Api\Problema;

enum ErrorDeCanales: string
{
    case CanalApagado = 'canal_apagado';
    case NoRecibePedidos = 'no_recibe_pedidos';
    case PlatoNoDisponible = 'plato_no_disponible';
    case PrecioCambio = 'precio_cambio';
    case BajoElMinimo = 'bajo_el_minimo';
    case DemasiadosPorConfirmar = 'demasiados_por_confirmar';
    case CambioNoPermitido = 'cambio_de_pedido_no_permitido';
    case FaltaRepartidor = 'falta_repartidor';
    case VentaNoCorresponde = 'venta_no_corresponde';
    case YaCobrado = 'pedido_ya_cobrado';
    case SinCupo = 'sin_cupo';
    case FueraDeHorario = 'fuera_de_horario';
    case ReservaNoPermitida = 'cambio_de_reserva_no_permitido';
    case FilaResuelta = 'fila_resuelta';

    /** @param  array<string, mixed>  $adicionales */
    public function problema(array $adicionales = []): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::CanalApagado => ['No está disponible', 'Este local no atiende de esta forma por ahora. Consulta con el personal.'],
            self::NoRecibePedidos => ['Ahora no recibimos pedidos', 'El local no está atendiendo pedidos en este momento. Inténtalo más tarde.'],
            self::PlatoNoDisponible => ['Un plato ya no está disponible', 'Uno de los platos se acaba de agotar. Quítalo de tu pedido y continúa.'],
            self::PrecioCambio => ['El total cambió', 'Los precios se actualizaron mientras elegías. Revisa el nuevo total y confirma otra vez.'],
            self::BajoElMinimo => ['Falta para el mínimo', 'Tu pedido no llega al mínimo para el reparto. Agrega algo más.'],
            self::DemasiadosPorConfirmar => ['Hay pedidos por confirmar', 'Esta mesa ya tiene varios pedidos en espera. Avísale al mozo para que los confirme.'],
            self::CambioNoPermitido => ['Ese cambio no corresponde', 'El pedido ya cambió de estado. Actualiza la pantalla.'],
            self::FaltaRepartidor => ['Falta el repartidor', 'Elige quién lleva el pedido antes de enviarlo.'],
            self::VentaNoCorresponde => ['La venta no corresponde', 'Esa venta no es de este local o no está cobrada.'],
            self::YaCobrado => ['El pedido ya se cobró', 'Este pedido ya tiene su venta. Actualiza la pantalla.'],
            self::SinCupo => ['Ya no hay mesas a esa hora', 'Elige otra hora, otro ambiente u otra fecha.'],
            self::FueraDeHorario => ['Esa hora no se puede reservar', 'Elige una de las horas disponibles.'],
            self::ReservaNoPermitida => ['Ese cambio no corresponde', 'La reserva ya cambió de estado. Actualiza la pantalla.'],
            self::FilaResuelta => ['Ya no está en la fila', 'Este grupo ya salió de la fila. Actualiza la pantalla.'],
        };

        return new Problema($this, 409, $titulo, $detalle, [], $adicionales);
    }
}
