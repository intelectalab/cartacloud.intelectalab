import type { Peticion } from './ejemplos';

const componente = (
  id: number,
  producto_id: number,
  nombre: string,
  sustitutos: unknown[] = [],
) => ({
  id,
  producto_id,
  nombre,
  activo: true,
  area_preparacion_id: 1,
  cantidad_mil: 1000,
  sustitutos,
});

export const COMBO = {
  id: 40,
  tipo: 'combo',
  nombre: 'Combo A',
  categoria_id: 1,
  descripcion: null,
  area_preparacion_id: null,
  tanda_sugerida: 'fondo',
  activo: true,
  componentes: [
    componente(1, 1, 'Plato A'),
    componente(2, 2, 'Plato B', [
      { producto_id: 3, nombre: 'Plato C', activo: true, recargo_cent: 250 },
    ]),
  ],
  precios: [{ lista_precio_id: 1, lista: 'Salón', precio_cent: 2500 }],
};

export const PROMOCION = {
  id: 7,
  nombre: 'Martes de dos',
  tipo: 'nxm',
  regla: {
    porcentaje_bp: null,
    monto_cent: null,
    lleva: 2,
    paga: 1,
    precio_cent: null,
    tope_cent: null,
    minimo_cent: null,
    producto_ids: [1],
    categoria_ids: [],
    canales: ['salon'],
    dias: [2],
    hora_desde: '18:00',
    hora_hasta: null,
  },
  desde: '2026-12-01',
  hasta: null,
  locales: [],
  requiere_cupon: true,
  usos_maximos: null,
  usos_por_cliente: null,
  activa: true,
  estado: 'vigente',
  usos: 0,
};

const REGLA = {
  id: 5,
  producto_id: 1,
  sugerir_producto_id: 2,
  texto: 'Va bien con esto',
  prioridad: 10,
  activa: true,
  plato: 'Plato A',
  sugerido: 'Plato B',
};

const PUNTOS = {
  cliente_id: 3,
  programa_activo: true,
  saldo: 120,
  valor_cent: 600,
  vencen_pronto: 20,
  canje: null,
  movimientos: [
    {
      id: 1,
      puntos: 120,
      motivo: 'acumulacion',
      monto_cent: 12000,
      nota: null,
      venta_id: null,
      creado_en: '2026-12-30T18:00:00Z',
    },
  ],
};

const lista = (...datos: unknown[]) => ({ datos, siguiente_cursor: null });

const LECTURAS: Record<string, unknown> = {
  '/v1/combos': lista(COMBO),
  '/v1/combos/40': COMBO,
  '/v1/productos/40': COMBO,
  '/v1/promociones': lista(PROMOCION),
  '/v1/promociones/7': PROMOCION,
  '/v1/promociones/7/cupones': lista({
    id: 9,
    codigo: 'VERANO',
    usos_maximos: 100,
    usos: 4,
    activo: true,
  }),
  '/v1/reglas-maridaje': lista(REGLA),
  '/v1/reglas-maridaje/5': REGLA,
  '/v1/locales/1/sugerencias': {
    calculado_en: '2026-12-31T09:00:00Z',
    dias: 90,
    ventas_como_minimo: 5,
    datos: [
      {
        producto_id: 1,
        plato: 'Plato A',
        sugerir_producto_id: 3,
        sugerido: 'Plato C',
        puntaje_bp: 4200,
        juntos: 21,
      },
    ],
  },
  '/v1/programa-puntos': {
    activo: false,
    cent_por_punto: null,
    valor_punto_cent: null,
    vence_meses: null,
    canje: null,
  },
  '/v1/clientes/3/puntos': PUNTOS,
  '/v1/carta/importacion/plantilla': { nombre: 'plantilla-carta.xlsx', contenido_base64: 'UEs=' },
  '/v1/reportes/promociones': {
    desde: '2026-12-31',
    hasta: '2026-12-31',
    datos: [
      {
        promocion_id: 7,
        nombre: 'Martes de dos',
        usos: 4,
        descuento_cent: 8000,
        venta_neta_cent: 40000,
        costo_cent: 15000,
        clientes: 3,
        clientes_nuevos: 1,
      },
    ],
  },
  '/v1/reportes/sugerencias': {
    desde: '2026-12-31',
    hasta: '2026-12-31',
    datos: [
      {
        producto_id: 1,
        plato: 'Plato A',
        sugerir_producto_id: 2,
        sugerido: 'Plato B',
        fuente: 'regla',
        mostradas: 10,
        aceptadas: 4,
        aceptacion_bp: 4000,
        venta_neta_cent: 9000,
      },
    ],
  },
};

const conCuerpo = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });

export function comercialDePrueba({ metodo, ruta }: Peticion): Response | undefined {
  if (metodo === 'GET') {
    if (/^\/v1\/modificadores\/\d+\/insumos$/.test(ruta)) {
      return conCuerpo({
        insumos: [{ insumo_id: 1, delta_mil: -50000, nombre: 'Ají amarillo', unidad: 'g' }],
      });
    }
    return LECTURAS[ruta] === undefined ? undefined : conCuerpo(LECTURAS[ruta]);
  }
  if (/^\/v1\/modificadores\/\d+\/insumos$/.test(ruta)) return conCuerpo({ insumos: [] });
  if (ruta === '/v1/combos') return conCuerpo(COMBO, 201);
  if (ruta === '/v1/promociones') return conCuerpo(PROMOCION, 201);
  return undefined;
}
