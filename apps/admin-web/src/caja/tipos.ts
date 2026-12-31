export interface EstadoDeCaja {
  id: number;
  nombre: string;
  local: string;
  equipo: string | null;
  ultimo_contacto: string | null;
  sin_subir: number | null;
  sin_subir_en: string | null;
  turno_id: string | null;
  abierto_en: string | null;
  abrio: string | null;
}

export interface TurnoDeCaja {
  id: string;
  local: string;
  caja: string;
  dia_operativo: string;
  estado: 'abierto' | 'cerrado_local' | 'cerrado';
  abrio: string;
  cerro: string | null;
  autorizo: string | null;
  abierto_en: string;
  cerrado_en: string | null;
  fondo_cent: number;
  esperado_cent: number | null;
  declarado_cent: number | null;
  diferencia_cent: number | null;
}

export interface TurnoCompleto extends TurnoDeCaja {
  declaraciones: {
    numero: number;
    declarado_en: string;
    declaro: string | null;
    autorizo: string | null;
    por_forma: {
      forma_pago: string;
      esperado_cent: number;
      declarado_cent: number;
      diferencia_cent: number;
    }[];
  }[];
  movimientos: {
    id: string;
    tipo: string;
    monto_cent: number;
    causa: string;
    persona: string;
    ocurrido_en: string;
  }[];
}

export const FORMAS: Record<string, string> = {
  efectivo: 'Efectivo',
  tarjeta: 'Tarjeta',
  yape: 'Yape',
  plin: 'Plin',
  transferencia: 'Transferencia',
  tarjeta_regalo: 'Tarjeta de regalo',
};
