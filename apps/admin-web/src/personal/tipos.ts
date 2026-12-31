export interface Integrante {
  id: number;
  nombre: string;
  puesto: string | null;
  costo_hora_cent: number | null;
}

export interface Resumen {
  segundos: number;
  costo_cent: number;
  porcentaje_bp: number | null;
  exceso_cent: number | null;
}

export interface HorasDePersona {
  usuario_id: number;
  nombre: string;
  puesto: string | null;
  programado_seg: number;
  trabajado_seg: number;
  diferencia_seg: number;
  costo_real_cent: number;
  marcas_sin_pareja: number;
  sin_costo: boolean;
}

export interface CostoLaboral {
  venta_neta_cent: number;
  meta_laboral_bp: number | null;
  programado: Resumen;
  real: Resumen;
  personas: HorasDePersona[];
}

export interface Turno {
  id: number;
  local_id: number;
  usuario_id: number;
  fecha: string;
  inicio: string;
  fin: string;
  puesto: string | null;
  segundos: number;
  costo_cent: number;
}

export interface Marca {
  id: string;
  persona: string;
  local: string;
  tipo: 'entrada' | 'salida';
  ocurrido_en: string;
  sin_pareja: boolean;
  corrigio: string | null;
  motivo: string | null;
}

export type Regla = 'horas' | 'partes_iguales' | 'horas_ponderadas';

export interface LineaDeReparto {
  usuario_id: number;
  nombre: string;
  puesto: string | null;
  horas_mil: number;
  factor_bp: number;
  monto_cent: number;
}

export interface RepartoCalculado {
  pozo_cent: number;
  impedimentos: { codigo: string; detalle: string }[];
  lineas: LineaDeReparto[];
  revision: string;
}

export interface Liquidacion {
  id: number;
  local: string;
  desde: string;
  hasta: string;
  pozo_cent: number;
  regla: Regla;
  cerro: string;
  cerrada_en: string;
}

export interface LiquidacionCompleta extends Liquidacion {
  pozo_actual_cent: number;
  lineas: LineaDeReparto[];
}

export const REGLAS: Record<Regla, string> = {
  horas: 'Por horas trabajadas',
  partes_iguales: 'En partes iguales',
  horas_ponderadas: 'Por horas y puesto',
};

export const REPARTOS = {
  propinas: { nombre: 'Propinas', capacidad: 'propina.liquidar', uno: 'Propina' },
  recargos: { nombre: 'Recargo al consumo', capacidad: 'recargo.liquidar', uno: 'Recargo' },
} as const;

export type TipoDeReparto = keyof typeof REPARTOS;

export function horas(segundos: number): string {
  const minutos = Math.round(Math.abs(segundos) / 60);
  const resto = minutos % 60;
  const texto = `${String(Math.floor(minutos / 60))} h${resto === 0 ? '' : ` ${String(resto)} min`}`;
  return segundos < 0 && minutos > 0 ? `-${texto}` : texto;
}
