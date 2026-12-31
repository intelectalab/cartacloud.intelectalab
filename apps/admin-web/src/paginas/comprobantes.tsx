import {
  CircleAlert,
  CircleCheck,
  CircleX,
  Clock,
  FileX2,
  Send,
  type LucideIcon,
} from 'lucide-react';

export type Estado = 'emitido' | 'enviado' | 'aceptado' | 'observado' | 'rechazado' | 'baja';

export interface Comprobante {
  id: string;
  tipo: '01' | '03' | '07' | '08';
  numero: string;
  emitido_en: string;
  estado: Estado;
  regimen_igv: string;
  total_gravado_cent: number;
  total_igv_cent: number;
  total_icbper_cent: number;
  total_recargo_cent: number;
  importe_total_cent: number;
  pdf_url: string | null;
  xml_url: string | null;
}

export const TIPOS: Record<Comprobante['tipo'], string> = {
  '01': 'Factura',
  '03': 'Boleta',
  '07': 'Nota de crédito',
  '08': 'Nota de débito',
};

export const ESTADOS: Record<Estado, { nombre: string; tono: string; icono: LucideIcon }> = {
  emitido: { nombre: 'Emitido', tono: 'neutro', icono: Clock },
  enviado: { nombre: 'Enviado', tono: 'acento', icono: Send },
  aceptado: { nombre: 'Aceptado', tono: 'bien', icono: CircleCheck },
  observado: { nombre: 'Observado', tono: 'atencion', icono: CircleAlert },
  rechazado: { nombre: 'Rechazado', tono: 'mal', icono: CircleX },
  baja: { nombre: 'De baja', tono: 'neutro', icono: FileX2 },
};

export function EstadoDeComprobante({ estado }: { estado: Estado }) {
  const { nombre, tono, icono: Icono } = ESTADOS[estado];
  return (
    <span className={`insignia insignia-${tono}`}>
      <Icono size={14} aria-hidden />
      {nombre}
    </span>
  );
}
