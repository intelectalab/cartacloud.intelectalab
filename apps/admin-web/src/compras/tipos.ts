export interface Orden {
  id: number;
  numero: number;
  proveedor_id: number;
  proveedor: string;
  entrega_en: string | null;
  total_cent: number;
  cantidad_de_insumos: number;
  estado: 'emitida' | 'parcial' | 'recibida' | 'cancelada';
  creado_en: string;
}

export interface LineaDeOrden {
  insumo_id: number;
  nombre: string;
  unidad_compra: string;
  cantidad_compra_mil: number;
  precio_unit_cent: number;
  total_cent: number;
  recibido_mil: number;
  falta_mil: number;
}

export interface OrdenCompleta extends Orden {
  local_id: number;
  nota: string | null;
  pidio: string | null;
  cancelado_por: string | null;
  cancelado_en: string | null;
  cancelado_motivo: string | null;
  lineas: LineaDeOrden[];
  fuera_de_la_orden: {
    insumo_id: number;
    nombre: string;
    unidad_compra: string;
    recibido_mil: number;
  }[];
  recepciones: {
    id: number;
    doc_proveedor: string | null;
    total_cent: number;
    recibido_en: string;
  }[];
}

export interface Cuenta {
  id: number;
  proveedor_id: number;
  proveedor: string;
  recepcion_id: number;
  doc_proveedor: string | null;
  monto_cent: number;
  saldo_cent: number;
  vence_en: string | null;
  estado: 'por_pagar' | 'vencida' | 'pagada';
  creado_en: string;
}

export interface Pago {
  id: number;
  monto_cent: number;
  forma: string;
  referencia: string | null;
  caja: string | null;
  pagado_en: string;
  registrado_por: string | null;
  anulado_en: string | null;
  anulado_por: string | null;
  anulado_motivo: string | null;
}

export interface CuentaCompleta extends Cuenta {
  local_id: number;
  pagos: Pago[];
}

export interface Saldos {
  saldo_cent: number;
  vencido_cent: number;
  proveedores: { proveedor_id: number; proveedor: string; saldo_cent: number }[];
}

export interface CajaAbierta {
  turno_id: string;
  caja: string;
  abrio: string | null;
}

export const ESTADOS_DE_ORDEN: Record<Orden['estado'], string> = {
  emitida: 'Por recibir',
  parcial: 'Recibida en parte',
  recibida: 'Recibida',
  cancelada: 'Cancelada',
};

export const ESTADOS_DE_CUENTA: Record<Cuenta['estado'], string> = {
  por_pagar: 'Por pagar',
  vencida: 'Vencida',
  pagada: 'Pagada',
};

export const FORMAS_DE_PAGO = [
  { valor: 'efectivo', nombre: 'Efectivo' },
  { valor: 'transferencia', nombre: 'Transferencia' },
  { valor: 'yape', nombre: 'Yape' },
  { valor: 'plin', nombre: 'Plin' },
  { valor: 'tarjeta', nombre: 'Tarjeta' },
];

export const comoOpciones = (nombres: Record<string, string>) =>
  Object.entries(nombres).map(([valor, nombre]) => ({ valor, nombre }));
