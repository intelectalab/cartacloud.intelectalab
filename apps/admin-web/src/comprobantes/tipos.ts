import type { Comprobante, Estado } from '../paginas/comprobantes';

export interface Enlace {
  id: string;
  tipo: Comprobante['tipo'];
  numero: string;
  estado: Estado;
  emitido_en: string;
  importe_total_cent: number;
}

export interface LineaDeComprobante {
  orden: number;
  descripcion: string;
  cantidad_mil: number;
  precio_unit_cent: number;
  valor_venta_cent: number;
  igv_cent: number;
  icbper_bolsas: number | null;
}

export interface EnvioASunat {
  intento: number;
  enviado_en: string;
  resultado: 'aceptado' | 'observado' | 'rechazado' | 'error_red' | 'error_sunat';
  codigo_sunat: string | null;
  mensaje: string | null;
}

export interface ComprobanteCompleto extends Comprobante {
  local_id: number;
  venta_id: string | null;
  local: string | null;
  serie: string;
  cliente_tipo_doc: string | null;
  cliente_num_doc: string | null;
  cliente_nombre: string | null;
  cliente_direccion: string | null;
  total_exonerado_cent: number;
  total_inafecto_cent: number;
  motivo_nota: string | null;
  emisor: {
    ruc: string;
    razon_social: string;
    nombre_comercial: string | null;
    direccion: string | null;
  };
  lineas: LineaDeComprobante[];
  que_paso: string;
  que_hacer: string | null;
  envios: EnvioASunat[];
  resumen: { numero: string; estado: string } | null;
  baja: {
    numero: string | null;
    estado: string;
    motivo: string;
    mensaje: string | null;
    pedida_en: string;
    pedida_por: string | null;
  } | null;
  modifica: Enlace | null;
  reemplaza_a: Enlace | null;
  notas: Enlace[];
  tiene_xml: boolean;
  tiene_constancia: boolean;
  qr: string;
  valor_resumen: string | null;
  puede: {
    nota: boolean;
    baja: boolean;
    factura: boolean;
    reenvio: boolean;
    emitir_de_nuevo: boolean;
  };
}

export const RESULTADOS: Record<EnvioASunat['resultado'], string> = {
  aceptado: 'SUNAT lo aceptó',
  observado: 'Aceptado con observación',
  rechazado: 'SUNAT lo rechazó',
  error_red: 'No hubo conexión con SUNAT',
  error_sunat: 'SUNAT no pudo recibirlo',
};

export const BAJAS: Record<string, string> = {
  generada: 'Pedida, por comunicar',
  enviada: 'Comunicada, sin respuesta',
  aceptada: 'Aceptada por SUNAT',
  rechazada: 'Rechazada por SUNAT',
};
