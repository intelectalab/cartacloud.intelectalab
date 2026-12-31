import type {
  Autorizacion,
  Canal,
  Cortesia,
  CuponAplicado,
  Descuento,
  ModificadorElegido,
  PlatoAnulado,
  PlatoDelCombo,
} from '../datos/tipos';

export interface CortesiaEnElNodo extends Cortesia {
  parte: { lineaId: string; cantidadMil: number } | null;
}
export interface AjusteDeLinea {
  descuento: Descuento | null;
  cortesia: CortesiaEnElNodo | null;
  autorizaciones: Autorizacion[];
}
export interface AjusteDeCuenta {
  descuento: Descuento | null;
  autorizaciones: Autorizacion[];
  cupones: CuponAplicado[];
}

export interface DatosDeLinea {
  cajaId: number | null;
  componentes: PlatoDelCombo[];
  modificadores: ModificadorElegido[];
}

export interface LineaDelNodo {
  id: string;
  productoId: number;
  nombre: string;
  cantidadMil: number;
  precioCent: number;
  modificadores: ModificadorElegido[];
  nota: string;
  afectacionIgv: string;
  aplicaIcbper: boolean;
  areaPreparacionId: number | null;
  descuento: AjusteDeLinea | null;
  componentes: unknown;
  datos: DatosDeLinea | null;
  agregadoPor: number;
  agregadoEn: string;
  tanda: number | null;
  envio: string;
  enviadoCocinaEn: string | null;
  cantidadAnuladaMil: number;
}
export interface CuentaDelNodo {
  ventaId: string;
  version: number;
  estado: 'abierta' | 'en_cobro' | 'cobrada' | 'unida' | 'sin_venta';
  canal: Canal;
  mesaId: number | null;
  mesasUnidas: number[];
  numeroPedido: number | null;
  diaOperativo: string;
  abiertaEn: string;
  mozoId: number;
  porCobrarDesde: string | null;
  descuento: AjusteDeCuenta | null;
  enCobro: { dispositivoId: string; nombre: string; desde: string } | null;
  lineas: LineaDelNodo[];
  anulaciones: PlatoAnulado[];
}

export type EstadoDeComanda = 'recibido' | 'en_preparacion' | 'listo' | 'entregado';
export interface Comanda {
  comandaId: string;
  ventaId: string;
  areaPreparacionId: number;
  tanda: number;
  esAnadido: boolean;
  esAnulacion: boolean;
  mesaTexto: string;
  mozoId: number;
  mozo: string;
  enviadaEn: string;
  estado: EstadoDeComanda;
  listoEn: string | null;
  items: { id: string; cantidadMil: number; texto: string; modificadores: string[] }[];
}

export interface Trabajo {
  trabajoId: string;
  tipo: 'comanda' | 'precuenta' | 'comprobante' | 'prueba' | 'abrir_cajon';
  titulo: string;
  impresoraId: number;
  impresora: string;
  estado: 'en_cola' | 'imprimiendo' | 'impreso' | 'error' | 'incierto';
  detalle: string | null;
}

export type TipoDeOperacionEnElNodo =
  | 'abrir_cuenta'
  | 'agregar_linea'
  | 'cambiar_linea'
  | 'quitar_linea'
  | 'descontar'
  | 'enviar_tanda'
  | 'anular_linea'
  | 'unir_mesas'
  | 'dividir'
  | 'transferir'
  | 'pedir_precuenta'
  | 'tomar_para_cobro'
  | 'soltar_cobro'
  | 'cerrar_por_cobro';

export interface OperacionEnElNodo {
  tipo: TipoDeOperacionEnElNodo;
  datos: Record<string, unknown>;
}

export interface PedidoDeImpresion {
  tipo: Exclude<Trabajo['tipo'], 'comanda'>;
  ventaId?: string;
  autorizacionId?: string;
  abrirCajon?: boolean;
  documento?: unknown;
  impresoraId?: number;
}
