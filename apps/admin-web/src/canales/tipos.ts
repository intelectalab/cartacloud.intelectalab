export const CANALES_PROPIOS = [
  { valor: 'qr_mesa', nombre: 'Desde la mesa' },
  { valor: 'para_llevar', nombre: 'Para llevar' },
  { valor: 'delivery', nombre: 'Delivery' },
  { valor: 'kiosco', nombre: 'Tablet de autopedido' },
] as const;

export const ESTADOS_DE_PEDIDO = [
  { valor: 'por_confirmar', nombre: 'Por confirmar' },
  { valor: 'recibido', nombre: 'Confirmado' },
  { valor: 'en_cocina', nombre: 'En cocina' },
  { valor: 'listo', nombre: 'Listo' },
  { valor: 'en_camino', nombre: 'En camino' },
  { valor: 'entregado', nombre: 'Entregado' },
  { valor: 'rechazado', nombre: 'Rechazado' },
  { valor: 'cancelado', nombre: 'Cancelado' },
] as const;

export const ESTADOS_DE_RESERVA = [
  { valor: 'pendiente', nombre: 'Por confirmar' },
  { valor: 'confirmada', nombre: 'Confirmada' },
  { valor: 'llego', nombre: 'Llegó' },
  { valor: 'no_llego', nombre: 'No llegó' },
  { valor: 'cancelada', nombre: 'Cancelada' },
] as const;

export type EstadoDePedido = (typeof ESTADOS_DE_PEDIDO)[number]['valor'];
export type EstadoDeReserva = (typeof ESTADOS_DE_RESERVA)[number]['valor'];

export const nombreEn = (
  lista: readonly { valor: string; nombre: string }[],
  valor: string,
): string => lista.find((una) => una.valor === valor)?.nombre ?? 'Sin dato';

export interface Pedido {
  id: string;
  local_id: number;
  codigo: string;
  canal: (typeof CANALES_PROPIOS)[number]['valor'];
  estado: EstadoDePedido;
  puede_pasar_a: EstadoDePedido[];
  mesa: number | null;
  nombre: string | null;
  telefono: string | null;
  zona_nombre: string | null;
  direccion: string | null;
  referencia: string | null;
  nota: string | null;
  para_llevar: boolean;
  forma_de_pago: 'en_caja' | 'al_recibir';
  bolsas: number;
  consumo_cent: number;
  icbper_cent: number;
  envio_cent: number;
  total_cent: number;
  repartidor_id: number | null;
  repartidor: string | null;
  venta_id: string | null;
  motivo: string | null;
  creado_en: string;
  enlace: string;
  lineas: {
    id: number | string;
    nombre: string;
    cantidad_mil: number;
    total_cent: number;
    opciones: { nombre: string }[];
    nota: string | null;
  }[];
}

export interface Reserva {
  id: number;
  local_id: number;
  nombre: string;
  telefono: string | null;
  personas: number;
  origen: string;
  estado: EstadoDeReserva;
  puede_pasar_a: EstadoDeReserva[];
  nota: string | null;
  motivo: string | null;
  cotizacion_id: number | null;
  ambiente: string | null;
  inicio: string;
  enlace: string | null;
}

export interface Espera {
  id: string;
  nombre: string;
  telefono: string | null;
  personas: number;
  resultado: 'sentado' | 'se_fue' | 'cancelo' | null;
  posicion: number | null;
  estimado_min: number | null;
  registrado_en: string;
  avisado_en: string | null;
  enlace: string | null;
}

export interface Enlace {
  id: number;
  tipo: 'local' | 'mesa' | 'autopedido' | 'listos';
  mesa: number | null;
  ambiente: string | null;
  direccion: string;
}

export interface Enlaces {
  empresa: string;
  carta_publica: boolean;
  mesas_sin_codigo: number;
  enlaces: Enlace[];
}

const enLima = new Intl.DateTimeFormat('es-PE', {
  timeZone: 'America/Lima',
  day: '2-digit',
  month: 'short',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

export const momento = (valor: string): string => enLima.format(new Date(valor));
export const minutos = (valor: number | null): string =>
  valor === null ? 'Sin dato' : `${String(valor)} min`;
