export type Modo = 'caja' | 'mozo' | 'cocina' | 'mostrador' | 'kiosco';

export interface Dispositivo {
  id: string;
  nombre: string;
  modo: Modo;
  clave: string;
}
export interface Usuario {
  id: number;
  nombre: string;
  capacidades: string[];
}
export interface Area {
  id: number;
  nombre: string;
  usa_pantalla: boolean;
}
export interface Impresora {
  id: number;
  nombre: string;
  conexion: 'red' | 'sistema';
  ip: string | null;
  puerto: number;
  nombre_sistema: string | null;
  ancho_mm: 58 | 80;
  area_preparacion_id: number | null;
  uso: 'comanda' | 'comprobante' | 'ambos';
  abre_cajon: boolean;
}
export interface Configuracion {
  local: { id: number; nombre: string };
  zona_horaria: string;
  origenes: string[];
  comprobante_sin_firma: 'permitido' | 'bloqueado';
  areas: Area[];
  impresoras: Impresora[];
  mesas: { id: number; numero: number }[];
  usuarios: Usuario[];
  dispositivos: Dispositivo[];
}

export type Canal = 'salon' | 'mostrador' | 'para_llevar';
export type Objeto = Record<string, unknown>;

export interface Modificador {
  modificador_id: number | null;
  nombre: string;
  precio_cent: number;
}
export interface Componente {
  texto: string;
  cantidad_mil: number;
  area_preparacion_id: number | null;
  modificadores: string[];
}
export interface Linea {
  id: string;
  producto_id: number | null;
  nombre: string;
  cantidad_mil: number;
  precio_cent: number;
  modificadores: Modificador[];
  nota: string;
  afectacion_igv: string;
  aplica_icbper: boolean;
  area_preparacion_id: number | null;
  componentes: Componente[];
  descuento: Objeto | null;
  datos: Objeto | null;
  agregado_por: number;
  agregado_en: string;
  tanda: number | null;
  envio: 'sin_enviar' | 'en_envio' | 'enviada';
  enviado_cocina_en: string | null;
  cantidad_anulada_mil: number;
}
export interface Anulacion {
  anulacion_id: string;
  linea_id: string;
  cantidad_mil: number;
  causa: string;
  causa_texto: string | null;
  ya_preparado: boolean;
  autorizacion_id: string;
  autorizacion: Objeto | null;
  usuario_id: number;
  ocurrido_en: string;
}
export interface Cuenta {
  venta_id: string;
  version: number;
  estado: 'abierta' | 'en_cobro' | 'cobrada' | 'unida' | 'sin_venta';
  canal: Canal;
  mesa_id: number | null;
  mesas_unidas: number[];
  numero_pedido: number | null;
  dia_operativo: string;
  comensales: number | null;
  abierta_en: string;
  mozo_id: number;
  por_cobrar_desde: string | null;
  descuento: Objeto | null;
  en_cobro: { dispositivo_id: string; nombre: string; desde: string } | null;
  unida_a: string | null;
  cobrada_en: string | null;
  motivo_de_cierre: string | null;
  lineas: Linea[];
  anulaciones: Anulacion[];
}

export type EstadoDeComanda = 'recibido' | 'en_preparacion' | 'listo' | 'entregado';
export interface ItemDeComanda {
  id: string;
  linea_id: string;
  cantidad_mil: number;
  texto: string;
  modificadores: string[];
}
export interface Comanda {
  comanda_id: string;
  venta_id: string;
  area_preparacion_id: number;
  tanda: number;
  es_anadido: boolean;
  es_anulacion: boolean;
  mesa_texto: string;
  mozo_id: number;
  mozo: string;
  enviada_en: string;
  recibida_en: string | null;
  estado: EstadoDeComanda;
  en_preparacion_en: string | null;
  listo_en: string | null;
  entregado_en: string | null;
  items: ItemDeComanda[];
}

export type TipoDeTrabajo = 'comanda' | 'precuenta' | 'comprobante' | 'prueba' | 'abrir_cajon';
export type EstadoDeTrabajo = 'en_cola' | 'imprimiendo' | 'impreso' | 'error' | 'incierto';
export interface Trabajo {
  trabajo_id: string;
  tipo: TipoDeTrabajo;
  titulo: string;
  impresora_id: number;
  impresora: string;
  estado: EstadoDeTrabajo;
  codigo: string | null;
  detalle: string | null;
  intentos: number;
  impreso_en: string | null;
  comanda_id: string | null;
  venta_id: string | null;
}

export interface Renglon {
  cantidad_mil: number;
  texto: string;
  detalle: string[];
  importe_cent: number;
}
export interface Importe {
  texto: string;
  importe_cent: number;
}
export interface Precuenta {
  encabezado: string[];
  cuenta: string;
  atendio: string;
  hora: string;
  lineas: Renglon[];
  subtotales: Importe[];
  total_cent: number;
  pie: string[];
}
export interface Comprobante {
  encabezado: string[];
  tipo: '01' | '03';
  serie: string;
  correlativo: number;
  emitido_en: string;
  cliente: { documento: string; nombre: string; direccion: string | null } | null;
  lineas: Renglon[];
  subtotales: Importe[];
  total_cent: number;
  en_letras: string | null;
  pagos: Importe[];
  qr: string | null;
  valor_resumen: string | null;
  pie: string[];
}

export interface Quien {
  dispositivo: Dispositivo;
  usuario: Usuario;
}
