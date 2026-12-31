export interface Revision {
  id: number;
  tipo: string;
  local_id: number;
  local: string;
  titulo: string;
  que_paso: string;
  nota: string | null;
  creado_en: string;
  resuelto_en: string | null;
  resuelto_por: string | null;
}

export interface RevisionCompleta extends Revision {
  que_hacer: string;
  equipo: string | null;
  turno_id: string | null;
  insumo_id: number | null;
  venta: {
    numero_pedido: number | string | null;
    caja: string | null;
    cajero: string | null;
    cobrada_en: string | null;
    total_cent: number;
    estado: string;
    comprobantes: string[];
  } | null;
}

export interface ResumenDeRevisiones {
  pendientes: number;
  por_tipo: Record<string, number>;
}

export const TIPOS_DE_REVISION = [
  { valor: 'calculo_difiere', nombre: 'Importes que no coinciden' },
  { valor: 'numeracion_irregular', nombre: 'Números salteados' },
  { valor: 'rechazo_sync', nombre: 'Operaciones no guardadas' },
  { valor: 'reloj_desfasado', nombre: 'Relojes fuera de hora' },
  { valor: 'stock_negativo', nombre: 'Stock en negativo' },
  { valor: 'comprobante_rechazado', nombre: 'Comprobantes rechazados' },
  { valor: 'tarjeta_regalo_sin_red', nombre: 'Tarjetas de regalo sin internet' },
  { valor: 'sin_permiso', nombre: 'Acciones sin permiso' },
  { valor: 'fuera_de_turno', nombre: 'Fuera de turno' },
];
