import type { Peticion } from './ejemplos';

export const COTIZACION = {
  id: 7,
  local_id: 1,
  codigo: 'EVE-0007',
  cliente_id: 3,
  cliente_nombre: 'Rosa Quispe',
  tipo_evento: 'Boda',
  personas: 100,
  fecha_evento: '2027-02-20T20:00:00-05:00',
  duracion_horas: 5,
  ambiente_id: 1,
  vigente_hasta: '2027-01-31',
  horas_personal_proyectadas: null,
  total_cent: 708000,
  por_persona_cent: 7080,
  estado: 'borrador',
  puede_pasar_a: ['enviada', 'cancelada'],
  creada_en: '2026-12-31T10:00:00-05:00',
  cancelada_motivo: null,
  horas_personal_reales: null,
  lineas: [
    {
      id: 1,
      producto_id: null,
      descripcion: 'Buffet criollo',
      cantidad_mil: 100000,
      precio_unit_cent: 5900,
      total_cent: 590000,
      costo_unit_mc: 2000000,
    },
  ],
  cargos: [{ id: 1, concepto: 'mozos', descripcion: null, monto_cent: 118000, costo_cent: 60000 }],
  adelantos: [] as unknown[],
  adelantado_cent: 0,
  saldo_cent: 708000,
  costos: {
    platos_sin_costo: 0,
    proyectado_cent: 260000,
    ganancia_proyectada_cent: 340000,
    margen_proyectado_bp: 5667,
    real_cent: null,
    ganancia_real_cent: null,
    margen_real_bp: null,
  } as Record<string, number | null> | null,
};

export const CLIENTE = {
  id: 3,
  nombre: 'Rosa Quispe',
  tipo_doc: '1',
  num_doc: '45678912',
  telefono: '987654321',
  correo: null,
  creado_en: '2026-12-01T10:00:00-05:00',
  anonimizado_en: null as string | null,
  direcciones: [{ id: 1, direccion: 'Jr. Puno 210', referencia: null }],
  consentimientos: [
    {
      finalidad: 'servicio',
      otorgado: true,
      canal: 'presencial',
      texto_aceptado: 'Acepto',
      registrado_en: '2026-12-01T10:00:00-05:00',
    },
  ],
  consumo: { visitas: 4, total_cent: 32000, ultima_visita: '2026-12-15' },
};

const TARJETA = {
  id: 5,
  terminacion: 'K7QX',
  saldo_cent: 20000,
  vence_en: null,
  cliente_id: null,
  creada_en: '2026-12-01T10:00:00-05:00',
  estado: 'vigente',
};

const { costos: _costos, adelantado_cent, saldo_cent, ...documento } = COTIZACION;

const LECTURAS: Record<string, unknown> = {
  '/v1/cotizaciones': {
    datos: [{ ...COTIZACION, margen_cotizado_bp: 5667, margen_real_bp: null }],
    siguiente_cursor: null,
  },
  '/v1/cotizaciones/7': COTIZACION,
  '/v1/cotizaciones/7/platos': {
    datos: [{ producto_id: 11, nombre: 'Lomo saltado', precio_cent: 3500, costo_unit_mc: null }],
  },
  '/v1/cotizaciones/7/documento': {
    ...documento,
    adelantado_cent,
    saldo_cent,
    empresa: { nombre: 'Mi restaurante', razon_social: 'Mi restaurante SAC', ruc: '20123456789' },
    local: { nombre: 'Centro', direccion: 'Av. Principal 123' },
    ambiente: 'Terraza',
    pie: 'Gracias por elegirnos.',
  },
  '/v1/clientes': { datos: [CLIENTE], siguiente_cursor: null },
  '/v1/clientes/3': CLIENTE,
  '/v1/clientes/3/exportacion': { ficha: CLIENTE, consentimientos: [], historial: {} },
  '/v1/tarjetas-regalo': { datos: [TARJETA], siguiente_cursor: null },
  '/v1/tarjetas-regalo/5': {
    ...TARJETA,
    codigo: 'ABCD-EFGH-JKMN-K7QX',
    movimientos: [
      { id: 1, tipo: 'carga', monto_cent: 20000, verificar: false, creado_en: TARJETA.creada_en },
    ],
  },
  '/v1/reportes/eventos': {
    cartera_cent: 708000,
    confirmado_cent: 1200000,
    tasa_cierre_bp: 6250,
    margen_real_bp: null,
    por_tipo: [
      { tipo: 'Boda', eventos: 2, personas: 180, total_cent: 1200000, margen_real_bp: 3850 },
    ],
    sobre_costo: [
      {
        id: 7,
        cliente_nombre: 'Rosa Quispe',
        fecha_evento: '2026-12-20T20:00:00-05:00',
        proyectado_cent: 260000,
        real_cent: 291200,
        exceso_bp: 1200,
      },
    ],
  },
};

export function eventosDePrueba({ metodo, ruta }: Peticion): Response | undefined {
  const cuerpo = metodo === 'GET' ? LECTURAS[ruta] : undefined;
  return cuerpo === undefined ? undefined : new Response(JSON.stringify(cuerpo), { status: 200 });
}
