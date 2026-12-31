export type EstadoDeImpresora =
  'sin_comprobar' | 'lista' | 'sin_papel' | 'abierta' | 'sin_respuesta';

export interface LocalConNodo {
  local_id: number;
  local: string;
  codigo_vence_en: string | null;
  nodo: {
    id: string;
    version: string | null;
    encendido: boolean;
    ip_local: string | null;
    registrado_en: string;
    ultimo_contacto: string | null;
    impresoras: { id: number; nombre: string; estado: EstadoDeImpresora }[];
    impresoras_del_sistema: string[];
  } | null;
}

export interface Prueba {
  orden_id: string;
  estado: 'pendiente' | 'impreso' | 'error' | 'incierto' | 'sin_respuesta';
  detalle: string | null;
}

export const ESTADOS_DE_IMPRESORA: Record<EstadoDeImpresora, string> = {
  sin_comprobar: 'Sin comprobar',
  lista: 'Lista para imprimir',
  sin_papel: 'Sin papel',
  abierta: 'Tapa abierta',
  sin_respuesta: 'No responde',
};

export function estadoDelNodo({ nodo, codigo_vence_en }: LocalConNodo): string {
  if (nodo !== null) return nodo.encendido ? 'Encendido' : 'Apagado';
  return codigo_vence_en === null ? 'Sin activar' : 'Esperando su código';
}

export function resultadoDe({ estado, detalle }: Prueba): string {
  if (estado === 'pendiente') return 'Enviando la prueba';
  if (estado === 'impreso') return 'La prueba salió';
  if (estado === 'sin_respuesta') return 'El programa del local no respondió. Vuelve a probar.';
  if (estado === 'incierto') return 'Se cortó al imprimir. Revisa el papel.';
  return detalle ?? 'No se pudo imprimir. Revisa la impresora.';
}
