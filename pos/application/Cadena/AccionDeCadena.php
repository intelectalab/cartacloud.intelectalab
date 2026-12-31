<?php

namespace Pos\Application\Cadena;

enum AccionDeCadena: string
{
    case CrearPlantilla = 'lista.crear';
    case EditarPlantilla = 'lista.editar';
    case ArchivarPlantilla = 'lista.archivar';
    case ReactivarPlantilla = 'lista.reactivar';
    case EmpezarLista = 'lista.empezar';
    case ResponderLista = 'lista.responder';
    case FirmarLista = 'lista.firmar';
    case AnularLista = 'lista.anular';
    case ReportarIncidencia = 'incidencia.reportar';
    case AtenderIncidencia = 'incidencia.atender';
    case ResolverIncidencia = 'incidencia.resolver';
    case CopiarLocal = 'local.copiar';
    case InvitarFranquicia = 'franquicia.invitar';
    case AnularInvitacion = 'franquicia.anular_invitacion';
    case UnirFranquicia = 'franquicia.unir';
    case EditarFranquicia = 'franquicia.editar';
    case CompartirVentas = 'franquicia.compartir_ventas';
    case TerminarFranquicia = 'franquicia.terminar';
    case PrepararRegalia = 'regalia.preparar';
    case AnularRegalia = 'regalia.anular';
    case PublicarCarta = 'carta_maestra.publicar';
    case AdoptarCarta = 'carta_maestra.adoptar';
    case AutorizarExcepcion = 'carta_maestra.autorizar_excepcion';
    case RetirarExcepcion = 'carta_maestra.retirar_excepcion';
    case RegistrarLote = 'lote.registrar';
    case PedirACentral = 'pedido_central.crear';
    case DespacharPedido = 'pedido_central.despachar';
    case RecibirPedido = 'pedido_central.recibir';
    case AnularPedido = 'pedido_central.anular';
}
