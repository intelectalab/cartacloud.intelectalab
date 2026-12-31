<?php

namespace Pos\Application\Costeo;

enum AccionDeCosteo: string
{
    case CrearInsumo = 'insumo.crear';
    case EditarInsumo = 'insumo.editar';
    case ArchivarInsumo = 'insumo.archivar';
    case ReactivarInsumo = 'insumo.reactivar';
    case CrearProveedor = 'proveedor.crear';
    case EditarProveedor = 'proveedor.editar';
    case ArchivarProveedor = 'proveedor.archivar';
    case ReactivarProveedor = 'proveedor.reactivar';
    case VerReceta = 'receta.ver';
    case GuardarReceta = 'receta.guardar_version';
    case RecibirCompra = 'compra.recibir';
    case EmitirOrden = 'orden_compra.emitir';
    case EditarOrden = 'orden_compra.editar';
    case CancelarOrden = 'orden_compra.cancelar';
    case PagarAProveedor = 'pago_proveedor.registrar';
    case AnularPagoAProveedor = 'pago_proveedor.anular';
    case RegistrarProduccion = 'produccion.registrar';
    case RegistrarMerma = 'merma.registrar';
    case AbrirConteo = 'conteo.abrir';
    case DeclararConteo = 'conteo.declarar';
    case CerrarConteo = 'conteo.cerrar';
    case ConfigurarAlertaDePrecio = 'alerta_precio.configurar';
}
