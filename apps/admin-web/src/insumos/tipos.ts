import type { Fila } from '../recursos/recursos';

export type Insumo = Fila & {
  nombre: string;
  unidad_compra: string;
  unidad_consumo: string;
  factor_conversion: number;
  modo_descarga: string;
  es_preparacion: boolean;
  activo: boolean;
  alergeno_ids?: number[];
};

export interface Existencia {
  id: number;
  nombre: string;
  unidad_consumo: string;
  unidad_compra: string;
  factor_conversion: number;
  stock_minimo_mil: number | null;
  cantidad_mil: number;
  estado: 'normal' | 'bajo_minimo' | 'negativo';
  costo_promedio_mc: number | null;
  valor_cent: number | null;
}

export interface ResumenDeExistencias {
  insumos: number;
  por_comprar: number;
  en_negativo: number;
  valor_cent: number | null;
  por_modo: { modo: string; insumos: number; ejemplos: string[] }[];
}

export interface ResumenDeMermas {
  registros: number;
  costo_cent: number | null;
  por_clase: {
    clase: string;
    registros: number | null;
    costo_cent: number | null;
    parte_bp: number | null;
  }[];
}

export interface Movimiento {
  id: number;
  creado_en: string;
  tipo: string;
  cantidad_mil: number;
  costo_unit_mc: number | null;
  saldo_mil: number;
}

export interface Merma {
  id: string | number;
  ocurrido_en: string;
  clase: string;
  causa: string | null;
  detalle: string | null;
  insumo: string | null;
  producto: string | null;
  unidad_consumo: string | null;
  cantidad_mil: number;
  costo_cent: number | null;
  registrado_por: string | null;
}

export interface Produccion {
  id: string;
  creado_en: string;
  insumo: string;
  unidad_consumo: string;
  cantidad_mil: number;
  costo_unit_mc: number | null;
}

export interface Compra {
  id: number;
  proveedor: string;
  tipo_comprobante: string;
  doc_proveedor: string | null;
  total_cent: number;
  estado: 'por_pagar' | 'vencida' | 'pagada' | null;
  recibido_en: string;
}

export interface AlertaDePrecio {
  insumo_id: number;
  nombre: string;
  unidad_compra: string;
  variacion_bp: number;
  costo_anterior_cent: number;
  costo_nuevo_cent: number;
  platos: {
    producto_id: number;
    nombre: string;
    margen_antes_bp: number | null;
    margen_despues_bp: number | null;
  }[];
}

export interface DetalleDeUnaCompra extends Compra {
  orden?: { id: number; numero: number } | null;
  cuenta?: { id: number; saldo_cent: number } | null;
  recibido_por: string | null;
  lineas: {
    id: number;
    insumo_id: number;
    nombre: string;
    unidad_compra: string;
    cantidad_compra_mil: number;
    precio_unit_compra_cent: number;
    igv_unit_compra_cent: number;
    da_credito_fiscal: boolean;
    costo_unit_compra_cent: number;
  }[];
  alertas: AlertaDePrecio[];
}

export interface Conteo {
  id: number;
  estado: string;
  iniciado_en: string;
  iniciado_por: string | null;
  declarado_en: string | null;
  cerrado_en: string | null;
}

export interface LineaContada {
  insumo_id: number;
  nombre: string;
  unidad_consumo: string;
  contado_mil: number;
  diferencia_mil: number | null;
  valor_cent: number | null;
  causa: string | null;
}

export interface DetalleDeUnConteo extends Conteo {
  local_id: number;
  lineas: LineaContada[];
}

export interface VersionDeReceta {
  id: number;
  numero: number;
  vigente: boolean;
  vigente_desde: string;
  rendimiento_mil: number;
  procedimiento: string | null;
  ingredientes: {
    insumo_id: number;
    nombre: string;
    unidad_consumo: string;
    es_preparacion: boolean;
    cantidad_neta_mil: number;
    rendimiento_bp: number;
    cantidad_bruta_mil: number;
    costo_mc: number | null;
  }[];
}

export interface RecetaAbierta {
  version: VersionDeReceta | null;
  alergenos: string[];
  costo: {
    costo_mc: number;
    costo_unit_mc: number;
    sin_costo: { insumo_id: number; nombre: string }[];
  } | null;
}

export const COMPROBANTES_DE_COMPRA = [
  { valor: 'factura', nombre: 'Factura' },
  { valor: 'boleta', nombre: 'Boleta' },
  { valor: 'sin_comprobante', nombre: 'Sin comprobante' },
];

export const CAUSAS_DE_MERMA = [
  { valor: 'vencimiento', nombre: 'Se venció' },
  { valor: 'dano', nombre: 'Se dañó' },
  { valor: 'robo', nombre: 'Robo' },
  { valor: 'otro', nombre: 'Otra causa' },
];

export const CLASES_DE_MERMA = [
  { valor: 'almacen', nombre: 'De almacén' },
  { valor: 'servicio', nombre: 'De servicio' },
];

export const ESTADOS_DE_CONTEO = [
  { valor: 'contando', nombre: 'Contando' },
  { valor: 'por_revisar', nombre: 'Por revisar' },
  { valor: 'cerrado', nombre: 'Cerrado' },
];

export const MOVIMIENTOS: Record<string, string> = {
  venta: 'Venta',
  compra: 'Compra',
  merma: 'Merma',
  ajuste_conteo: 'Ajuste por conteo',
  produccion_entrada: 'Se produjo',
  produccion_salida: 'Se usó en una producción',
  traslado_entrada: 'Llegó de otro local',
  traslado_salida: 'Salió a otro local',
  evento: 'Evento',
};

export const nombreDeOpcion = (
  opciones: readonly { valor: string; nombre: string }[],
  valor: string | null,
): string | null => opciones.find((una) => una.valor === valor)?.nombre ?? null;
