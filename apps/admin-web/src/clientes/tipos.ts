import type { Fila } from '../recursos/recursos';

export type EstadoDeTarjeta = 'vigente' | 'consumida' | 'vencida' | 'anulada';

export const ESTADOS_DE_TARJETA: Record<EstadoDeTarjeta, string> = {
  vigente: 'Vigente',
  consumida: 'Consumida',
  vencida: 'Vencida',
  anulada: 'Anulada',
};

export interface TarjetaDeRegalo {
  id: number;
  terminacion: string;
  saldo_cent: number;
  vence_en: string | null;
  cliente_id: number | null;
  creada_en: string;
  estado: EstadoDeTarjeta;
}

export interface Consentimiento {
  finalidad: 'servicio' | 'marketing';
  otorgado: boolean;
  canal: string;
  texto_aceptado: string;
  registrado_en: string;
}

export type Cliente = Fila & {
  id: number;
  nombre: string | null;
  telefono: string | null;
  correo: string | null;
  anonimizado_en: string | null;
  direcciones: { id: number; direccion: string; referencia: string | null }[];
  consentimientos: Consentimiento[];
  consumo: { visitas: number; total_cent: number; ultima_visita: string | null };
};
