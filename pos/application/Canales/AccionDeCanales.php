<?php

namespace Pos\Application\Canales;

enum AccionDeCanales: string
{
    case CrearEnlaces = 'enlace_publico.crear';
    case RenovarEnlace = 'enlace_publico.renovar';
    case RecibirPedido = 'pedido_en_linea.recibir';
    case CambiarPedido = 'pedido_en_linea.cambiar_estado';
    case AsignarRepartidor = 'pedido_en_linea.asignar_repartidor';
    case CobrarPedido = 'pedido_en_linea.cobrar';
    case CrearReserva = 'reserva.crear';
    case CambiarReserva = 'reserva.cambiar_estado';
    case UnirseALaFila = 'fila.unirse';
    case AvisarEnLaFila = 'fila.avisar';
    case ResolverLaFila = 'fila.resolver';
}
