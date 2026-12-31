import { ESTADOS_DE_COTIZACION, type Fila } from '../recursos/recursos';

export type Estado = 'borrador' | 'enviada' | 'confirmada' | 'vencida' | 'cerrada' | 'cancelada';

export interface Linea {
  id: number;
  producto_id: number | null;
  descripcion: string;
  cantidad_mil: number;
  precio_unit_cent: number;
  total_cent: number;
  costo_unit_mc?: number | null;
}

export interface Cargo {
  id: number;
  concepto: string;
  descripcion: string | null;
  monto_cent: number;
  costo_cent?: number | null;
}

export interface Adelanto {
  id: number;
  monto_cent: number;
  forma: string;
  comprobante: string | null;
  registrado_en: string;
  anulado: boolean;
}

export interface Costos {
  platos_sin_costo: number;
  proyectado_cent: number;
  ganancia_proyectada_cent: number | null;
  margen_proyectado_bp: number | null;
  real_cent: number | null;
  ganancia_real_cent: number | null;
  margen_real_bp: number | null;
}

export type Cotizacion = Fila & {
  id: number;
  local_id: number;
  codigo: string;
  cliente_id: number | null;
  cliente_nombre: string;
  tipo_evento: string;
  personas: number;
  fecha_evento: string;
  duracion_horas: number;
  ambiente_id: number | null;
  vigente_hasta: string;
  total_cent: number;
  por_persona_cent: number;
  estado: Estado;
  puede_pasar_a: Estado[];
  cancelada_motivo: string | null;
  horas_personal_proyectadas: number | null;
  horas_personal_reales: number | null;
  lineas: Linea[];
  cargos: Cargo[];
  adelantos: Adelanto[];
  adelantado_cent: number;
  saldo_cent: number;
  costos: Costos | null;
};

export const CONCEPTOS = [
  { valor: 'mozos', nombre: 'Mozos' },
  { valor: 'alquiler', nombre: 'Alquiler' },
  { valor: 'traslado', nombre: 'Traslado' },
  { valor: 'otro', nombre: 'Otro' },
];

export const FORMAS = [
  { valor: 'efectivo', nombre: 'Efectivo' },
  { valor: 'tarjeta', nombre: 'Tarjeta' },
  { valor: 'yape', nombre: 'Yape' },
  { valor: 'plin', nombre: 'Plin' },
  { valor: 'transferencia', nombre: 'Transferencia' },
];

export const nombreDelEstado = (estado: string): string =>
  ESTADOS_DE_COTIZACION.find(({ valor }) => valor === estado)?.nombre ?? estado;

export const nombreDelCargo = ({ concepto, descripcion }: Cargo): string =>
  descripcion ?? CONCEPTOS.find(({ valor }) => valor === concepto)?.nombre ?? concepto;
