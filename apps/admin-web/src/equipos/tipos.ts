import { TIPOS, type Comprobante } from '../paginas/comprobantes';

export interface CajaConEquipo {
  caja_id: number;
  caja: string;
  local: string;
  activa: boolean;
  equipo: {
    nombre: string;
    modo: 'caja' | 'mostrador';
    desfase_ms: number | null;
    version_app: string | null;
    registrado_en: string;
    ultimo_contacto: string | null;
  } | null;
  series: {
    id: number;
    tipo: Comprobante['tipo'];
    serie: string;
    ultimo_correlativo_recibido: number;
  }[];
  codigo_vence_en: string | null;
}

export type CajaCompleta = CajaConEquipo & {
  series_congeladas: {
    tipo: Comprobante['tipo'];
    serie: string;
    ultimo_correlativo_recibido: number;
    congelada_motivo: string | null;
    congelada_en: string | null;
  }[];
  anteriores: {
    nombre: string;
    registrado_en: string;
    revocado_en: string | null;
    revocado_motivo: string | null;
  }[];
};

export const tipoDeSerie = (tipo: Comprobante['tipo']): string => TIPOS[tipo];

export const ultimoNumero = (numero: number): string =>
  numero === 0 ? 'Sin usar' : `Último número: ${String(numero)}`;

const DESFASE_MAXIMO_MS = 600_000;

export const relojDesfasado = (desfase: number | null): boolean =>
  desfase !== null && Math.abs(desfase) > DESFASE_MAXIMO_MS;

export const USOS_DEL_SALON = [
  { valor: 'mozo', nombre: 'Mozo' },
  { valor: 'cocina', nombre: 'Cocina o barra' },
] as const;

export interface EquipoDelSalon {
  id: string;
  nombre: string;
  modo: (typeof USOS_DEL_SALON)[number]['valor'];
  local: string;
  desfase_ms: number | null;
  ultimo_contacto: string | null;
}
