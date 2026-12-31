import { fechaCorta } from '../util/formato';

export type Estado = 'listo' | 'faltan_dias' | 'faltan_ventas' | 'faltan_marcas' | 'no_incluido';

export interface VentaPrevista {
  fecha: string;
  venta_neta_cent: number;
  cuentas: number;
  feriado: string | null;
  feriado_sin_comparacion: boolean;
  franjas: { hora: number; venta_neta_cent: number; cuentas: number }[];
}

export interface Pronostico {
  estado: Estado;
  dias_que_faltan: number;
  dias: VentaPrevista[];
}

export interface Dotacion {
  estado: Estado;
  dias_que_faltan: number;
  dias: { fecha: string; franjas: { hora: number; sugeridas: number; programadas: number }[] }[];
}

export type TipoDeAviso =
  'venta_baja' | 'venta_alta' | 'ticket_bajo' | 'ticket_alto' | 'anulaciones_altas';

export interface AvisoDeCifra {
  id: number;
  tipo: TipoDeAviso;
  dia: string;
  valor: number;
  habitual: number;
  vista: boolean;
}

export interface ResumenDelDia {
  dia: string;
  estado: Estado;
  texto: string | null;
  redactado_por: 'ia' | 'plantilla' | null;
}

const semana = new Intl.DateTimeFormat('es-PE', { timeZone: 'UTC', weekday: 'long' });

export function diaConNombre(dia: string): string {
  const nombre = semana.format(new Date(`${dia}T00:00:00Z`));
  return `${nombre.charAt(0).toUpperCase()}${nombre.slice(1)} ${fechaCorta(dia).slice(0, 5)}`;
}
