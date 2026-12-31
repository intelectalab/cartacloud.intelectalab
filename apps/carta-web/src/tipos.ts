import type { Borrador } from '@panel/formulario/campos';

export type Canal = 'qr_mesa' | 'para_llevar' | 'delivery' | 'kiosco';
export type EstadoDePedido =
  | 'por_confirmar'
  | 'recibido'
  | 'en_cocina'
  | 'listo'
  | 'en_camino'
  | 'entregado'
  | 'rechazado'
  | 'cancelado';

export interface Lugar {
  empresa: string;
  marca: Borrador;
  local: { nombre: string; direccion: string };
}

export interface Zona {
  id: number;
  nombre: string;
  costo_cent: number;
}

export interface Portal extends Lugar {
  tipo: 'local' | 'mesa' | 'autopedido' | 'listos';
  portal: Partial<Record<'titulo' | 'texto' | 'horario', string | null>>;
  legales: Partial<Record<'terminos' | 'privacidad' | 'cambios', string | null>>;
  mesa: number | null;
  canales: Canal[];
  recibe_pedidos: boolean;
  confirma_mozo: boolean;
  recargo_consumo_bp: number;
  recargo_texto: string | null;
  bolsa_cent: number | null;
  reservas: boolean;
  reserva_dias: number;
  fila: boolean;
  delivery_minimo_cent: number;
  zonas: Zona[];
}

export interface Opcion {
  id: number;
  nombre: string;
  precio_cent: number;
}

export interface Grupo {
  id: number;
  nombre: string;
  minimo: number;
  maximo: number;
  opciones: Opcion[];
}

export interface Plato {
  id: number;
  categoria_id: number;
  variante_de_id: number | null;
  nombre: string;
  descripcion: string | null;
  foto_url: string | null;
  precio_cent: number | null;
  alergenos: string[] | null;
  grupos: Grupo[];
}

export interface Carta {
  categorias: { id: number; nombre: string }[];
  platos: Plato[];
}

export interface PedidoSeguido extends Lugar {
  codigo: string;
  canal: Canal;
  estado: EstadoDePedido;
  mesa: number | null;
  para_llevar: boolean;
  forma_de_pago: 'en_caja' | 'al_recibir';
  consumo_cent: number;
  bolsas: number;
  icbper_cent: number;
  envio_cent: number;
  total_cent: number;
  motivo: string | null;
  puede_cancelar: boolean;
  lineas: {
    nombre: string;
    cantidad_mil: number;
    total_cent: number;
    nota: string | null;
    opciones: string[];
  }[];
}

export interface ReservaSeguida extends Lugar {
  estado: 'pendiente' | 'confirmada' | 'llego' | 'no_llego' | 'cancelada';
  personas: number;
  inicio: string;
  ambiente: string | null;
  puede_cancelar: boolean;
  mensaje: string | null;
  motivo: string | null;
}

export interface FilaSeguida extends Lugar {
  personas: number;
  posicion: number | null;
  estimado_min: number | null;
  avisado: boolean;
  resultado: 'sentado' | 'se_fue' | 'cancelo' | null;
}
