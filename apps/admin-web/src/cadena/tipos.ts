export type Momento = 'apertura' | 'cierre' | 'auditoria';

export const MOMENTOS: Record<Momento, string> = {
  apertura: 'Apertura',
  cierre: 'Cierre',
  auditoria: 'Auditoría',
};

export const OPCIONES_DE_MOMENTO = Object.entries(MOMENTOS).map(([valor, nombre]) => ({
  valor,
  nombre,
}));

export interface Punto {
  id: number;
  texto: string;
  obligatorio: boolean;
  exige_foto: boolean;
  peso: number;
}

export interface Plantilla {
  id: number;
  nombre: string;
  momento: Momento;
  activa: boolean;
  puntos: number;
}

export interface PlantillaCompleta extends Omit<Plantilla, 'puntos'> {
  items: Punto[];
}

export const ESTADOS_DE_LISTA = {
  en_curso: 'Sin firmar',
  firmada: 'Firmada',
  anulada: 'Anulada',
} as const;

export interface ListaLlenada {
  id: string;
  local_id: number;
  plantilla_id: number;
  puntaje_bp: number | null;
  lista: string;
  momento: Momento;
  local: string;
  empezo: string | null;
  firmo: string | null;
  estado: keyof typeof ESTADOS_DE_LISTA;
  iniciado_en: string;
  firmado_en: string | null;
}

export interface PuntoRespondido extends Punto {
  respuesta: {
    cumple: boolean;
    comentario: string | null;
    con_foto: boolean;
    respondio: string | null;
    respondido_en: string;
  } | null;
}

export interface ListaCompleta extends ListaLlenada {
  anulada_motivo: string | null;
  faltan: number[];
  items: PuntoRespondido[];
}

export const ESTADOS_DE_INCIDENCIA = {
  abierta: 'Abierta',
  en_curso: 'En curso',
  resuelta: 'Resuelta',
} as const;

export interface Incidencia {
  id: number;
  local_id: number;
  ejecucion_id: string | null;
  descripcion: string;
  estado: keyof typeof ESTADOS_DE_INCIDENCIA;
  solucion: string | null;
  local: string;
  punto: string | null;
  reporto: string | null;
  atendio: string | null;
  creado_en: string;
  resuelta_en: string | null;
}

export interface Auditorias {
  datos: {
    local_id: number;
    local: string;
    auditorias: number;
    puntaje_bp: number | null;
    firmada_en: string | null;
  }[];
}

export interface Cumplimiento {
  datos: {
    plantilla_id: number;
    lista: string;
    momento: Momento;
    esperadas: number | null;
    firmadas: number;
    faltan: number | null;
  }[];
  faltantes: {
    dia: string;
    plantilla_id: number;
    lista: string;
    momento: Momento;
    local_id: number;
    local: string;
  }[];
  faltantes_en_total: number;
}

export interface CopiaDeLocal {
  local: string;
  areas: string[];
  listas: { nombre: string; canal: string | null; precios: number }[];
  categorias: number;
  platos: number;
  roles: string[];
}

export interface Franquicia {
  id: number;
  nombre: string;
  ruc: string;
  razon_social: string;
  regalia_bp: number;
  marketing_bp: number;
  comparte_reportes: boolean;
  desde: string;
  terminada_motivo: string | null;
  terminada_en: string | null;
}

export interface Invitacion {
  id: number;
  nombre: string;
  ruc: string;
  regalia_bp: number;
  marketing_bp: number;
  desde: string;
  vence_en: string;
}

export interface Importes {
  venta_neta_cent: number;
  regalia_bp: number;
  marketing_bp: number;
  regalia_cent: number;
  marketing_cent: number;
  total_cent: number;
}

export interface CalculoDeRegalia extends Importes {
  desde: string;
  hasta: string;
  mes_terminado: boolean;
}

export interface Regalia extends Importes {
  id: number;
  franquicia_id: number;
  franquicia: string;
  desde: string;
  hasta: string;
  facturada: boolean;
  preparada_en: string;
  anulada_en: string | null;
  anulada_motivo: string | null;
}

export interface RegaliaCompleta extends Regalia {
  factura: {
    ruc: string;
    razon_social: string;
    emitida: boolean;
    conceptos: { descripcion: string; porcentaje_bp: number; valor_cent: number }[];
  };
}

export interface FranquiciaComparada {
  franquicia_id: number;
  nombre: string;
  comparte_reportes: boolean;
  mes_por_preparar: string | null;
  cuentas: number | null;
  ticket_cent: number | null;
  venta_neta_cent: number | null;
  regalia_cent: number | null;
  marketing_cent: number | null;
  total_cent: number | null;
}

export interface ReporteDeFranquicias {
  datos: FranquiciaComparada[];
}

export interface EstadoDeCartaMaestra {
  hay_cambios: boolean;
  publicada: { numero: number; publicada_en: string; categorias: number; platos: number } | null;
}

export interface Excepcion {
  id: number;
  producto_id: number;
  producto: string;
  tipo: 'precio' | 'no_se_ofrece';
  precio_cent: number | null;
  autorizada_en: string;
}

export interface Marca {
  nombre: string;
  comparte_reportes: boolean;
  unida_en: string;
  desde: string | null;
  regalia_bp: number | null;
  marketing_bp: number | null;
  carta_numero: number | null;
  carta_adoptada_en: string | null;
}

export interface CambioDeCarta {
  tipo: 'categoria' | 'grupo' | 'opcion' | 'producto';
  nombre: string;
  cambio: 'nuevo' | 'cambia' | 'se_archiva';
  precio_cent: number | null;
}

export interface CartaRecibida {
  carta: { numero: number; publicada_en: string; cambios: CambioDeCarta[] } | null;
}

export interface Lote {
  id: number;
  codigo: string;
  central_id: number;
  central: string;
  insumo_id: number;
  insumo: string;
  unidad_consumo: string;
  teorico_mil: number;
  producido_mil: number;
  merma_mil: number;
  merma_bp: number | null;
  queda_mil: number;
  costo_unit_mc: number | null;
  producido_en: string;
}

export const ESTADOS_DE_PEDIDO = {
  pedido: 'Por despachar',
  despachado: 'En camino',
  recibido: 'Recibido',
  con_diferencia: 'Con diferencias',
  anulado: 'Anulado',
} as const;

export type EstadoDePedido = keyof typeof ESTADOS_DE_PEDIDO;

export interface LoteCompleto extends Lote {
  costo_total_cent: number | null;
  registro: string | null;
  destinos: {
    pedido_id: number;
    local: string;
    estado: EstadoDePedido;
    despachado_mil: number | null;
    recibido_mil: number | null;
    despachado_en: string | null;
  }[];
}

export interface RendimientoDeProducto {
  insumo_id: number;
  insumo: string;
  unidad_consumo: string;
  lotes: number;
  teorico_mil: number;
  producido_mil: number;
  merma_mil: number;
  merma_bp: number | null;
  costo_total_cent: number | null;
}

export interface ResumenDeCentral {
  lotes: number;
  costo_total_cent: number | null;
  pedidos: number;
  pedidos_con_diferencia: number;
  por_atender: number;
  productos: RendimientoDeProducto[];
}

export interface Pedido {
  id: number;
  local_origen_id: number;
  local: string;
  central_id: number;
  central: string;
  productos: number;
  estado: EstadoDePedido;
  pedido_en: string;
  despachado_en: string | null;
  recibido_en: string | null;
}

export interface LineaDePedido {
  id: number;
  insumo_id: number;
  insumo: string;
  unidad_consumo: string;
  es_preparacion: boolean;
  pedido_mil: number;
  despachado_mil: number | null;
  recibido_mil: number | null;
  lote_id: number | null;
  lote: string | null;
  costo_unit_mc: number | null;
}

export interface PedidoCompleto extends Pedido {
  nota: string | null;
  diferencia_nota: string | null;
  anulado_motivo: string | null;
  pidio: string | null;
  despacho: string | null;
  recibio: string | null;
  puede_recibir: boolean;
  lineas: LineaDePedido[];
}

export const comoOpciones = (nombres: Readonly<Record<string, string>>) =>
  Object.entries(nombres).map(([valor, nombre]) => ({ valor, nombre }));
