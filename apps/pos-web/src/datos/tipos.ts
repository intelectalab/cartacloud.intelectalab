import type { ReglaDePromocion, TipoDePromocion } from '@cartacloud/dominio-ts';
export type ModoDeEquipo = 'caja' | 'mozo' | 'cocina' | 'mostrador' | 'kiosco';
export type Canal = 'salon' | 'mostrador' | 'para_llevar';
export type FormaDePago =
  'efectivo' | 'tarjeta' | 'yape' | 'plin' | 'transferencia' | 'tarjeta_regalo' | 'cortesia';
export type TipoDeComprobante = '01' | '03';

export interface Empresa {
  id: number;
  ruc: string;
  razonSocial: string;
  nombreComercial: string | null;
  zonaHoraria: string;
  estadoSuscripcion: string;
}
export interface Local {
  id: number;
  nombre: string;
  direccion: string;
  horaCorte: string;
  recargoConsumoBp: number;
  recargoTexto: string | null;
  modoMostrador: boolean;
  horasSinSubir: number;
}
export interface Caja {
  id: number;
  nombre: string;
  orden: number;
}
export interface Ambiente {
  id: number;
  nombre: string;
  orden: number;
  cajaId: number;
}
export interface Mesa {
  id: number;
  ambienteId: number;
  numero: number;
  capacidad: number;
  forma: 'cuadrada' | 'redonda' | 'rectangular';
  posX: number;
  posY: number;
}
export interface Categoria {
  id: number;
  nombre: string;
  orden: number;
}
export interface Producto {
  id: number;
  categoriaId: number;
  varianteDeId: number | null;
  tipo: 'simple' | 'combo';
  nombre: string;
  descripcion: string | null;
  afectacionIgv: string;
  areaPreparacionId: number | null;
  aplicaIcbper: boolean;
}
export interface GrupoDeModificadores {
  id: number;
  nombre: string;
  minimo: number;
  maximo: number;
}
export interface Modificador {
  id: number;
  grupoId: number;
  nombre: string;
  precioCent: number;
}
export interface GrupoDeProducto {
  productoId: number;
  grupoId: number;
  orden: number;
}
export interface ComponenteDeCombo {
  id: number;
  comboId: number;
  productoId: number;
  cantidadMil: number;
  orden: number;
}
export interface ListaDePrecio {
  id: number;
  canal: string | null;
  localId: number | null;
}
export interface Precio {
  id: number;
  listaPrecioId: number;
  productoId: number;
  precioCent: number;
  vigenteDesde: string;
}
export interface SustitutoDeCombo {
  componenteId: number;
  productoId: number;
  recargoCent: number;
}
export interface Agotado {
  id: number;
  productoId: number;
}
export interface AreaDePreparacion {
  id: number;
  nombre: string;
  umbralAlertaSeg: number;
  umbralCriticoSeg: number;
  usaPantalla: boolean;
}
export interface Impresora {
  id: number;
  nombre: string;
  ip: string;
  puerto: number;
  anchoMm: 58 | 80;
  areaPreparacionId: number | null;
  uso: 'comanda' | 'comprobante' | 'ambos';
  abreCajon: boolean;
}
export interface SeccionPersonalizada {
  seccion: string;
  valores: Record<string, unknown>;
}
export type TipoDeMarca = 'entrada' | 'salida';
export interface UltimaMarca {
  id: number;
  tipo: TipoDeMarca;
  ocurridoEn: string;
}
export interface Promocion {
  id: number;
  nombre: string;
  tipo: TipoDePromocion;
  regla: ReglaDePromocion;
  requiereCupon: boolean;
  usosPorCliente: number | null;
  desde: string;
  hasta: string | null;
  disponibles: number | null;
}
export interface Cupon {
  id: number;
  promocionId: number;
  codigo: string;
  disponibles: number | null;
}
export interface NodoDelLocal {
  id: string;
  ip: string | null;
}
export interface PedidoDelDia {
  diaOperativo: string;
  numero: number;
}
export interface TasaDeImpuesto {
  regimen: string;
  vigenteDesde: string;
  vigenteHasta: string | null;
  tasaBp: number | null;
  montoUnidadCent: number | null;
}
export interface RegimenDeEmpresa {
  regimen: string;
  vigenteDesde: string;
}
export interface Usuario {
  id: number;
  nombre: string;
  usuarioPos: string;
  pinHash: string | null;
  pinSal: string | null;
  pinIteraciones: number | null;
  pidePin: boolean;
  capacidades: string[];
  autorizaLoPropio: string[];
  topes: { descuentoBp: number; cortesiaCent: number; faltanteCent: number };
}

export interface Maestros {
  empresa: Empresa;
  local: Local;
  caja: Caja;
  ambiente: Ambiente;
  mesa: Mesa;
  categoria: Categoria;
  producto: Producto;
  modificador_grupo: GrupoDeModificadores;
  modificador: Modificador;
  producto_modificador_grupo: GrupoDeProducto;
  combo_componente: ComponenteDeCombo;
  combo_sustituto: SustitutoDeCombo;
  area_preparacion: AreaDePreparacion;
  impresora: Impresora;
  personalizacion: SeccionPersonalizada;
  ultima_marca: UltimaMarca;
  pedido_del_dia: PedidoDelDia;
  nodo_local: NodoDelLocal;
  promocion: Promocion;
  cupon: Cupon;
  lista_precio: ListaDePrecio;
  precio: Precio;
  agotado: Agotado;
  tasa_impuesto: TasaDeImpuesto;
  empresa_regimen: RegimenDeEmpresa;
  usuario: Usuario;
}
export type Entidad = keyof Maestros;

export interface Maestro {
  entidad: Entidad;
  clave: string;
  datos: Maestros[Entidad];
}

export interface Serie {
  tipo: string;
  serie: string;
  ultimoCorrelativo: number;
  estado: 'activa' | 'congelada';
  ultimaEmision: string | null;
  modificaTipo?: string | null;
}

export interface Equipo {
  dispositivoId: string;
  token: string;
  nombre: string;
  modo: ModoDeEquipo;
  localId: number;
  cajaId: number | null;
}

export interface Reloj {
  desfaseMs: number;
  horaVista: number;
}

export interface Turno {
  id: string;
  operacionUuid: string | null;
  diaOperativo: string;
  abiertoPor: number;
  abiertoEn: string;
  fondoCent: number;
  continuado: boolean;
  estado: 'abierto' | 'cerrado_local' | 'cerrado';
  cerradoPor: number | null;
  cerradoEn: string | null;
  declaraciones: Declaracion[];
}
export interface Declaracion {
  id: string;
  numero: number;
  declaradoPor: number;
  declaradoEn: string;
  autorizacionId: string | null;
  detalle: DiferenciaPorForma[];
}
export interface DiferenciaPorForma {
  formaPago: FormaDePago;
  esperadoCent: number;
  declaradoCent: number;
}

export type TipoDeMovimiento = 'ingreso' | 'egreso';
export interface Movimiento {
  id: string;
  turnoId: string;
  tipo: TipoDeMovimiento;
  montoCent: number;
  causa: string;
  usuarioId: number;
  ocurridoEn: string;
}

export interface Descuento {
  tipo: 'porcentaje' | 'monto';
  valor: number;
  topeBp: number;
  aplicadoPor: number;
  autorizacionId: string | null;
}
export interface Cortesia {
  causa: string;
  aplicadaPor: number;
  autorizacionId: string | null;
}
export interface ModificadorElegido {
  modificadorId: number;
  nombre: string;
  precioCent: number;
  lineaComponenteId?: string;
}
export interface PlatoDelCombo {
  id: string;
  componenteId: number;
  productoId: number;
  nombre: string;
  cantidadMil: number;
  recargoCent: number;
  areaPreparacionId: number | null;
}
export interface CuponAplicado {
  cuponId: number;
  promocionId: number;
  codigo: string;
}
export interface PromocionAplicada {
  promocionId: number;
  cuponId: number | null;
  nombre: string;
  descuentoCent: number;
  lineas: { lineaId: string; descuentoCent: number }[];
}
export interface Linea {
  id: string;
  productoId: number;
  nombre: string;
  precioCent: number;
  modificadores: ModificadorElegido[];
  nota: string;
  cantidadMil: number;
  descuento: Descuento | null;
  cortesia: Cortesia | null;
  afectacionIgv: string;
  areaPreparacionId: number | null;
  aplicaIcbper: boolean;
  agregadoPor: number;
  agregadoEn: string;
  enviadoCocinaEn: string | null;
  tanda: number | null;
  parteDe: string | null;
  autorizaciones: Autorizacion[];
  componentes: PlatoDelCombo[];
}
export type CausaDeAnulacion = 'error_comanda' | 'cliente_cambio' | 'demora' | 'calidad' | 'otro';
export interface PlatoAnulado {
  anulacionId: string;
  lineaId: string;
  cantidadMil: number;
  causa: CausaDeAnulacion;
  causaTexto: string | null;
  yaPreparado: boolean;
  autorizacionId: string;
  autorizacion: Autorizacion | null;
  usuarioId: number;
  ocurridoEn: string;
}
export interface EnElNodo {
  version: number;
  cajaId: number | null;
  enCobro: { dispositivoId: string; nombre: string } | null;
}
export interface Anulacion {
  motivo: string;
  anuladaEn: string;
  anuladaPor: number;
  turnoId: string;
  autorizacionId: string;
}
export interface Cuenta {
  id: string;
  estado: 'abierta' | 'cobrada' | 'anulada' | 'unida' | 'sin_venta';
  canal: Canal;
  mesaId: number | null;
  mesasUnidas: number[];
  numeroPedido: number | null;
  turnoId: string;
  diaOperativo: string;
  abiertaEn: string;
  abiertaPor: number;
  porCobrarDesde: string | null;
  lineas: Linea[];
  descuento: Descuento | null;
  cobradaEn: string | null;
  pagos: Pago[];
  totalCent: number | null;
  operacionUuid: string | null;
  anulacion: Anulacion | null;
  nodo: EnElNodo | null;
  anuladas: Linea[];
  platosAnulados: PlatoAnulado[];
  autorizaciones: Autorizacion[];
  cupones: CuponAplicado[];
}
export interface Pago {
  id: string;
  forma: FormaDePago;
  montoCent: number;
  esPropina: boolean;
  recibidoCent: number | null;
  vueltoCent: number | null;
  referencia?: string;
}

export interface ClienteDelComprobante {
  tipoDoc: '6' | '1';
  numDoc: string;
  nombre: string;
}
export interface LineaDeComprobante {
  descripcion: string;
  cantidadMil: number;
  precioUnitCent: number;
  descuentoCent: number;
  totalCent: number;
  valorVentaCent: number;
  igvCent: number;
  tasaBp: number;
  afectacionIgv: string;
}
export interface Comprobante {
  id: string;
  cuentaId: string;
  tipo: TipoDeComprobante;
  serie: string;
  correlativo: number;
  emitidoEn: string;
  regimenIgv: string;
  cliente: ClienteDelComprobante | null;
  lineas: LineaDeComprobante[];
  totalGravadoCent: number;
  totalExoneradoCent: number;
  totalInafectoCent: number;
  totalIgvCent: number;
  totalIcbperCent: number;
  bolsas: number;
  totalRecargoCent: number;
  importeTotalCent: number;
}

export interface Autorizacion {
  id: string;
  capacidad: string;
  solicitadoPor: number;
  autorizadoPor: number;
  objetoTipo: string;
  objetoId: string;
  ocurridoEn: string;
}

export type TipoDeOperacion =
  | 'venta.registrar'
  | 'venta.anular'
  | 'agotado.cambiar'
  | 'marcacion.registrar'
  | 'item.anular'
  | 'comprobante.emitir'
  | 'nota_credito.emitir'
  | 'turno.abrir'
  | 'turno.cerrar'
  | 'caja.movimiento'
  | 'autorizacion.registrar'
  | 'bitacora.local';

export interface Operacion {
  secuencia: number;
  operacionUuid: string;
  tipo: TipoDeOperacion;
  horaDispositivo: string;
  usuarioId: number;
  dependeDe: string[];
  datos: Record<string, unknown>;
}
export interface Rechazo extends Operacion {
  motivo: string;
  detalle: string;
  rechazadaEn: string;
}

export interface IntentosDePin {
  usuarioId: number;
  fallos: number;
  bloqueadoHasta: number;
}

export interface NodoConocido {
  direccion: string;
  nodoId: string | null;
  impresoraId: number | null;
}
export interface TarjetaConsultada {
  huella: string;
  saldoCent: number;
  venceEn: string | null;
  consultadaEn: number;
}
export interface CierrePendiente {
  operacionUuid: string;
  cuentaId: string;
  usuarioId: number;
  cobradaEn: string;
}

export interface Ajustes {
  nodo: NodoConocido;
  tarjetas: TarjetaConsultada[];
  cierresEnElNodo: CierrePendiente[];
  equipo: Equipo;
  marca: string;
  reloj: Reloj;
  secuencia: number;
  pedidos: { dia: string; numero: number };
  revocado: boolean;
}
