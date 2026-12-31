<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

enum Capacidad: string
{
    case MesaAbrir = 'mesa.abrir';
    case PedidoTomar = 'pedido.tomar';
    case ComandaEnviar = 'comanda.enviar';
    case CuentaDividir = 'cuenta.dividir';
    case CuentaUnir = 'cuenta.unir';
    case CuentaTransferir = 'cuenta.transferir';
    case VentaCobrar = 'venta.cobrar';
    case PrecuentaImprimir = 'precuenta.imprimir';
    case ItemAnularEnviado = 'item.anular_enviado';
    case DescuentoSobreTope = 'descuento.sobre_tope';
    case CajonAbrirSinVenta = 'cajon.abrir_sin_venta';
    case PrecioModificarEnVenta = 'precio.modificar_en_venta';
    case TurnoCerrarConFaltante = 'turno.cerrar_con_faltante';
    case ComprobanteAnular = 'comprobante.anular';
    case CortesiaAplicar = 'cortesia.aplicar';
    case TurnoAbrir = 'turno.abrir';
    case TurnoCerrar = 'turno.cerrar';
    case CajaMovimiento = 'caja.movimiento';
    case CatalogoEditar = 'catalogo.editar';
    case PrecioEditar = 'precio.editar';
    case AgotadoMarcar = 'agotado.marcar';
    case RecetaVer = 'receta.ver';
    case RecetaVerCosto = 'receta.ver_costo';
    case RecetaEditar = 'receta.editar';
    case RecetaExportar = 'receta.exportar';
    case InventarioMover = 'inventario.mover';
    case InventarioContar = 'inventario.contar';
    case CompraRegistrar = 'compra.registrar';
    case PersonalProgramar = 'personal.programar';
    case PropinaLiquidar = 'propina.liquidar';
    case RecargoLiquidar = 'recargo.liquidar';
    case ReporteOperativo = 'reporte.operativo';
    case ReporteFinanciero = 'reporte.financiero';
    case UsuarioGestionar = 'usuario.gestionar';
    case RolGestionar = 'rol.gestionar';
    case DispositivoRegistrar = 'dispositivo.registrar';
    case ConfiguracionEditar = 'configuracion.editar';
    case DatosExportar = 'datos.exportar';
    case CadenaComparar = 'cadena.comparar';
    case FranquiciaGestionar = 'franquicia.gestionar';
    case CocinaCentralGestionar = 'cocina_central.gestionar';

    public function alcance(): Alcance
    {
        return match ($this) {
            self::CatalogoEditar,
            self::RecetaEditar,
            self::RecetaExportar,
            self::RolGestionar,
            self::DatosExportar,
            self::CadenaComparar,
            self::FranquiciaGestionar,
            self::CocinaCentralGestionar => Alcance::Empresa,
            self::PrecioEditar,
            self::RecetaVer,
            self::RecetaVerCosto,
            self::ReporteOperativo,
            self::ReporteFinanciero,
            self::DispositivoRegistrar,
            self::ConfiguracionEditar,
            self::UsuarioGestionar => Alcance::Ambos,
            default => Alcance::Local,
        };
    }
}
