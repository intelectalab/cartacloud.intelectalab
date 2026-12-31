import type { Peticion } from './ejemplos';

type Registro = Record<string, unknown>;

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const HORA = 3600;

const EQUIPO = [
  { id: 11, nombre: 'Ana Prueba', puesto: 'Cocina', costo_hora_cent: 1200 as number | null },
  { id: 12, nombre: 'Beto Prueba', puesto: 'Mozo', costo_hora_cent: 1000 as number | null },
  { id: 13, nombre: 'Carla Prueba', puesto: null, costo_hora_cent: null as number | null },
];

const COSTO = {
  venta_neta_cent: 500000,
  meta_laboral_bp: 2000,
  programado: { segundos: 16 * HORA, costo_cent: 17600, porcentaje_bp: 352, exceso_cent: 0 },
  real: { segundos: 15 * HORA, costo_cent: 16500, porcentaje_bp: 330, exceso_cent: 0 },
  personas: [
    {
      usuario_id: 11,
      nombre: 'Ana Prueba',
      puesto: 'Cocina',
      local: 'Local de prueba A',
      programado_seg: 8 * HORA,
      trabajado_seg: 7.5 * HORA,
      diferencia_seg: -0.5 * HORA,
      costo_real_cent: 9000,
      marcas_sin_pareja: 1,
      sin_costo: false,
    },
    {
      usuario_id: 19,
      nombre: 'Persona retirada',
      puesto: null,
      local: 'Local de prueba A',
      programado_seg: 8 * HORA,
      trabajado_seg: 7.5 * HORA,
      diferencia_seg: -0.5 * HORA,
      costo_real_cent: 7500,
      marcas_sin_pareja: 0,
      sin_costo: false,
    },
  ],
};

const LINEAS = [
  { usuario_id: 11, nombre: 'Ana Prueba', puesto: 'Cocina', horas_mil: 7500, factor_bp: 10000 },
  { usuario_id: 12, nombre: 'Beto Prueba', puesto: 'Mozo', horas_mil: 2500, factor_bp: 10000 },
].map((linea, i) => ({ ...linea, monto_cent: i === 0 ? 7500 : 2500 }));

const LIQUIDACION = {
  id: 1,
  local_id: 1,
  local: 'Local de prueba A',
  desde: '2026-12-01',
  hasta: '2026-12-15',
  pozo_cent: 10000,
  regla: 'horas',
  cerro: 'Persona de prueba',
  cerrada_en: '2026-12-16T15:00:00Z',
};

const TURNO_DE_CAJA = '0b5c1c5e-0000-4000-8000-000000000001';
const TURNOS_DE_CAJA = [
  {
    id: TURNO_DE_CAJA,
    local: 'Local de prueba A',
    caja: 'Caja de prueba',
    dia_operativo: '2026-12-30',
    estado: 'cerrado',
    abrio: 'Beto Prueba',
    cerro: 'Beto Prueba',
    autorizo: 'Ana Prueba',
    abierto_en: '2026-12-30T15:00:00Z',
    cerrado_en: '2026-12-31T04:00:00Z',
    fondo_cent: 20000,
    esperado_cent: 84000,
    declarado_cent: 83000,
    diferencia_cent: -1000,
  },
];

export function crearPersonalDePrueba() {
  const equipo = structuredClone(EQUIPO);
  let siguiente = 100;
  let turnos: Registro[] = [];
  let marcas: Registro[] = [
    {
      id: '0b5c1c5e-0000-4000-8000-000000000011',
      persona: 'Ana Prueba',
      local: 'Local de prueba A',
      tipo: 'entrada',
      ocurrido_en: '2026-12-30T23:05:00Z',
      sin_pareja: true,
      corrigio: null,
      motivo: null,
    },
  ];
  let repartos: Registro[] = [LIQUIDACION];
  const lista = (datos: unknown) => responder({ datos, siguiente_cursor: null });

  return ({ metodo, ruta, cuerpo, parametros }: Peticion): Response | undefined => {
    const datos = (cuerpo ?? {}) as Registro;
    const [, recurso = '', id = '', accion] = ruta.replace('/v1', '').split('/');
    if (recurso === 'personal') {
      if (metodo === 'GET') return lista(equipo);
      const persona = equipo.find((una) => String(una.id) === id);
      if (persona) persona.costo_hora_cent = datos['costo_hora_cent'] as number;
      return new Response(null, { status: 204 });
    }
    if (recurso === 'turnos-personal') {
      if (metodo === 'GET') {
        const { desde = '', hasta = '' } = parametros;
        return lista(
          turnos.filter(({ fecha }) => String(fecha) >= desde && String(fecha) <= hasta),
        );
      }
      if (accion === 'anulacion') {
        turnos = turnos.filter((turno) => String(turno['id']) !== id);
        return new Response(null, { status: 204 });
      }
      const turno = {
        ...turnos.find((uno) => String(uno['id']) === id),
        ...datos,
        ...(id === '' ? { id: siguiente++ } : {}),
        segundos: 8 * HORA,
        costo_cent: 9600,
      };
      turnos = [...turnos.filter((uno) => String(uno['id']) !== id), turno];
      return responder(turno, id === '' ? 201 : 200);
    }
    if (recurso === 'marcaciones') {
      if (metodo === 'GET') return lista(marcas);
      const anterior = marcas.find((una) => una['id'] === id);
      if (id !== '') marcas = marcas.filter((una) => una !== anterior);
      if (accion === 'anulacion') return new Response(null, { status: 204 });
      const nueva = {
        persona: equipo.find((una) => una.id === datos['usuario_id'])?.nombre,
        local: 'Local de prueba A',
        ...anterior,
        ...datos,
        id: String(siguiente++),
        sin_pareja: false,
        corrigio: 'Persona de prueba',
      };
      marcas = [nueva, ...marcas.map((una) => ({ ...una, sin_pareja: id !== '' }))];
      return responder(nueva, 201);
    }
    if (recurso === 'liquidaciones') {
      if (metodo === 'GET') {
        if (accion === undefined) return lista(id === 'propinas' ? repartos : []);
        const suyo = repartos.find((uno) => String(uno['id']) === accion);
        return suyo && responder({ ...suyo, pozo_actual_cent: 10500, lineas: LINEAS });
      }
      if (accion === 'calculo') {
        const impedimentos =
          datos['hasta'] === datos['desde']
            ? [{ codigo: 'periodo_abierto', detalle: 'Elige un periodo que termine antes de hoy.' }]
            : [];
        return responder({ pozo_cent: 10000, impedimentos, lineas: LINEAS, revision: 'r1' });
      }
      const cerrado = { ...LIQUIDACION, ...datos, id: siguiente++ };
      repartos = [cerrado, ...repartos];
      return responder(cerrado, 201);
    }
    if (ruta === '/v1/reportes/costo-laboral') return responder(COSTO);
    if (ruta === '/v1/reportes/cajas') {
      return responder({
        datos: [
          {
            id: 1,
            nombre: 'Caja de prueba',
            local: 'Local de prueba A',
            equipo: 'Tableta 1',
            ultimo_contacto: '2026-12-30T20:00:00Z',
            turno_id: TURNO_DE_CAJA,
            abierto_en: '2026-12-30T15:00:00Z',
            abrio: 'Beto Prueba',
            sin_subir: 3,
            sin_subir_en: '2026-12-30T20:00:00Z',
          },
          {
            id: 2,
            nombre: 'Caja sin usar',
            local: 'Local de prueba B',
            equipo: null,
            ultimo_contacto: null,
            turno_id: null,
            abierto_en: null,
            abrio: null,
          },
        ],
      });
    }
    if (recurso === 'turnos' && metodo === 'GET') {
      if (id === '') return lista(TURNOS_DE_CAJA);
      return responder({
        ...TURNOS_DE_CAJA[0],
        declaraciones: [
          {
            numero: 1,
            declarado_en: '2026-12-31T04:00:00Z',
            declaro: 'Beto Prueba',
            autorizo: 'Ana Prueba',
            por_forma: [
              {
                forma_pago: 'efectivo',
                esperado_cent: 24000,
                declarado_cent: 23000,
                diferencia_cent: -1000,
              },
              {
                forma_pago: 'yape',
                esperado_cent: 60000,
                declarado_cent: 60000,
                diferencia_cent: 0,
              },
            ],
          },
        ],
        movimientos: [
          {
            id: 'm1',
            tipo: 'egreso',
            monto_cent: 1000,
            causa: 'Compra de hielo',
            persona: 'Beto Prueba',
            ocurrido_en: '2026-12-30T18:00:00Z',
          },
        ],
      });
    }
    return undefined;
  };
}
