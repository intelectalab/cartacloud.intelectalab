import type { Peticion } from './ejemplos';

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const hecho = () => new Response(null, { status: 204 });
const pagina = (datos: unknown[]) => responder({ datos, siguiente_cursor: null });

export const FOTO = 'data:image/png;base64,iVBORw0KGgo=';
export const LISTA = '00000000-0000-4000-8000-0000000000a1';

const PLANTILLA = {
  id: 1,
  nombre: 'Apertura de prueba',
  momento: 'apertura',
  activa: true,
  items: [
    { id: 11, texto: 'La cocina está limpia', obligatorio: true, exige_foto: false, peso: 1 },
    { id: 12, texto: 'La cámara está fría', obligatorio: true, exige_foto: true, peso: 3 },
  ],
};

const INCIDENCIA = {
  id: 5,
  local_id: 1,
  ejecucion_id: LISTA,
  descripcion: 'La cámara no enfría',
  estado: 'abierta',
  solucion: null,
  local: 'Local de prueba A',
  punto: 'La cámara está fría',
  reporto: 'Persona de prueba',
  atendio: null,
  creado_en: '2026-12-30T15:00:00+00:00',
  resuelta_en: null,
};

const FRANQUICIA = {
  id: 3,
  nombre: 'Franquicia de prueba',
  ruc: '20000000001',
  razon_social: 'Empresa de prueba SAC',
  regalia_bp: 500,
  marketing_bp: 200,
  comparte_reportes: true,
  desde: '2026-01-01',
  terminada_motivo: null,
  terminada_en: null,
};

const IMPORTES = {
  venta_neta_cent: 100000,
  regalia_bp: 500,
  marketing_bp: 200,
  regalia_cent: 5000,
  marketing_cent: 2000,
  total_cent: 7000,
};

const REGALIA = {
  ...IMPORTES,
  id: 8,
  franquicia_id: 3,
  franquicia: 'Franquicia de prueba',
  desde: '2026-10-01',
  hasta: '2026-10-31',
  facturada: false,
  preparada_en: '2026-11-02T15:00:00+00:00',
  anulada_en: null,
  anulada_motivo: null,
};

const LOTES = [21, 22].map((id) => ({
  id,
  codigo: `L-${String(id)}`,
  central_id: 9,
  central: 'Central de prueba',
  insumo_id: 4,
  insumo: 'Salsa de prueba',
  unidad_consumo: 'porción',
  teorico_mil: 10000,
  producido_mil: 9000,
  merma_mil: 1000,
  merma_bp: 1000,
  queda_mil: 6000,
  costo_unit_mc: 150000,
  producido_en: '2026-12-30T15:00:00+00:00',
}));

const linea = {
  id: 31,
  insumo_id: 4,
  insumo: 'Salsa de prueba',
  unidad_consumo: 'porción',
  es_preparacion: true,
  pedido_mil: 8000,
  despachado_mil: null as number | null,
  recibido_mil: null as number | null,
  lote_id: null as number | null,
  lote: null as string | null,
  costo_unit_mc: null,
};

const pedidoEn = (id: number, estado: 'pedido' | 'despachado') => ({
  id,
  local_origen_id: 1,
  local: 'Local de prueba A',
  central_id: 9,
  central: 'Central de prueba',
  productos: 1,
  estado,
  pedido_en: '2026-12-30T15:00:00+00:00',
  despachado_en: estado === 'pedido' ? null : '2026-12-30T16:00:00+00:00',
  recibido_en: null,
  nota: null,
  diferencia_nota: null,
  anulado_motivo: null,
  pidio: 'Persona de prueba',
  despacho: estado === 'pedido' ? null : 'Persona de prueba',
  recibio: null,
  puede_recibir: true,
  lineas: [
    estado === 'pedido' ? linea : { ...linea, despachado_mil: 8000, lote_id: 21, lote: 'L-21' },
  ],
});

const PEDIDOS = [pedidoEn(1, 'pedido'), pedidoEn(2, 'despachado')];

export function crearCadenaDePrueba() {
  const respuestas = new Map<number, Record<string, unknown>>();
  let firmada = false;
  let incidencia: Record<string, unknown> = INCIDENCIA;
  let marca: Record<string, unknown> | null = null;

  const lista = () => ({
    id: LISTA,
    local_id: 1,
    plantilla_id: 1,
    puntaje_bp: firmada ? 10000 : null,
    lista: PLANTILLA.nombre,
    momento: 'apertura',
    local: 'Local de prueba A',
    empezo: 'Persona de prueba',
    firmo: firmada ? 'Persona de prueba' : null,
    estado: firmada ? 'firmada' : 'en_curso',
    iniciado_en: '2026-12-30T15:00:00+00:00',
    firmado_en: firmada ? '2026-12-30T15:10:00+00:00' : null,
    anulada_motivo: null,
    faltan: PLANTILLA.items
      .filter(({ id }) => respuestas.get(id)?.['cumple'] !== true)
      .map(({ id }) => id),
    items: PLANTILLA.items.map((item) => ({ ...item, respuesta: respuestas.get(item.id) ?? null })),
  });

  return ({ metodo, ruta, cuerpo }: Peticion): Response | undefined => {
    const una = (relativa: string) => ruta === `/v1/${relativa}`;
    const datos = (cuerpo ?? {}) as Record<string, unknown>;
    if (metodo === 'GET') {
      if (una('listas-control')) return pagina([{ ...PLANTILLA, items: undefined, puntos: 2 }]);
      if (una('listas-control/1')) return responder(PLANTILLA);
      if (una('listas-llenadas')) return pagina([lista()]);
      if (una(`listas-llenadas/${LISTA}`)) return responder(lista());
      if (una(`listas-llenadas/${LISTA}/fotos/12`)) return responder({ foto: FOTO });
      if (una('incidencias')) return pagina([incidencia]);
      if (una('incidencias/5')) return responder(incidencia);
      if (una('reportes/listas-control')) {
        const de = (momento: string) => ({ lista: `Lista de ${momento}`, momento });
        return responder({
          datos: [
            { plantilla_id: 1, ...de('apertura'), esperadas: 21, firmadas: 21, faltan: 0 },
            { plantilla_id: 2, ...de('cierre'), esperadas: 21, firmadas: 19, faltan: 2 },
            { plantilla_id: 3, ...de('auditoria'), esperadas: null, firmadas: 4, faltan: null },
          ],
          faltantes: ['2026-12-30', '2026-12-29'].map((dia) => ({
            dia,
            plantilla_id: 2,
            ...de('cierre'),
            local_id: 1,
            local: 'Local de prueba A',
          })),
          faltantes_en_total: 2,
        });
      }
      if (una('reportes/auditorias')) {
        return responder({
          datos: [
            {
              local_id: 1,
              local: 'Local de prueba A',
              auditorias: 2,
              puntaje_bp: 8750,
              firmada_en: '2026-12-30T15:00:00+00:00',
            },
          ],
        });
      }
      if (una('locales/1/copia')) {
        return responder({
          local: 'Local de prueba A',
          areas: ['Cocina caliente', 'Barra'],
          listas: [{ nombre: 'Salón', canal: 'salon', precios: 4 }],
          categorias: 3,
          platos: 12,
          roles: ['Dueño', 'Cajero'],
          ajustes: {},
        });
      }
      if (una('franquicias')) return pagina([FRANQUICIA]);
      if (una('franquicias/3')) return responder(FRANQUICIA);
      if (una('franquicias/3/calculo')) {
        return responder({
          ...IMPORTES,
          desde: '2026-11-01',
          hasta: '2026-11-30',
          mes_terminado: true,
        });
      }
      if (una('franquicias/3/excepciones') || una('franquicias/invitaciones')) return pagina([]);
      if (una('regalias')) return pagina([REGALIA]);
      if (una('regalias/8')) {
        return responder({
          ...REGALIA,
          factura: {
            ruc: FRANQUICIA.ruc,
            razon_social: FRANQUICIA.razon_social,
            emitida: false,
            conceptos: [
              { descripcion: 'Regalía de octubre', porcentaje_bp: 500, valor_cent: 5000 },
              { descripcion: 'Marketing de octubre', porcentaje_bp: 200, valor_cent: 2000 },
            ],
          },
        });
      }
      if (una('reportes/franquicias')) {
        return responder({
          datos: [
            {
              ...IMPORTES,
              franquicia_id: 3,
              nombre: 'Franquicia de prueba',
              comparte_reportes: true,
              mes_por_preparar: '2026-11',
              cuentas: 10,
              ticket_cent: 10000,
            },
            {
              franquicia_id: 4,
              nombre: 'Franquicia reservada',
              comparte_reportes: false,
              mes_por_preparar: null,
              cuentas: null,
              ticket_cent: null,
              venta_neta_cent: null,
              regalia_cent: null,
              marketing_cent: null,
              total_cent: null,
            },
          ],
        });
      }
      if (una('carta-maestra')) return responder({ hay_cambios: true, publicada: null });
      if (una('mi-marca')) return responder({ marca });
      if (una('mi-marca/carta')) {
        return responder({
          carta: {
            numero: 2,
            publicada_en: '2026-12-30T15:00:00+00:00',
            cambios: [{ tipo: 'producto', nombre: 'Ceviche', cambio: 'nuevo', precio_cent: 3500 }],
          },
        });
      }
      if (una('lotes')) return pagina(LOTES);
      if (una('lotes/21')) {
        return responder({
          ...LOTES[0],
          costo_total_cent: 1350,
          registro: 'Persona de prueba',
          destinos: [
            {
              pedido_id: 2,
              local: 'Local de prueba A',
              estado: 'despachado',
              despachado_mil: 8000,
              recibido_mil: null,
              despachado_en: '2026-12-30T16:00:00+00:00',
            },
          ],
        });
      }
      if (una('reportes/cocina-central')) {
        return responder({
          lotes: 1,
          costo_total_cent: 1350,
          pedidos: 2,
          pedidos_con_diferencia: 0,
          por_atender: 1,
          productos: [],
        });
      }
      if (una('pedidos-central/centrales')) {
        return responder({ datos: [{ id: 9, nombre: 'Central de prueba' }] });
      }
      if (una('pedidos-central')) return pagina(PEDIDOS);
      return PEDIDOS.flatMap((pedido) =>
        una(`pedidos-central/${String(pedido.id)}`) ? [responder(pedido)] : [],
      )[0];
    }
    if (una('listas-llenadas')) return responder({ id: LISTA }, 201);
    if (una(`listas-llenadas/${LISTA}/respuestas`)) {
      respuestas.set(Number(datos['item_id']), {
        cumple: datos['cumple'],
        comentario: datos['comentario'] ?? null,
        con_foto: datos['foto'] !== undefined,
        respondio: 'Persona de prueba',
        respondido_en: '2026-12-30T15:05:00+00:00',
      });
      return hecho();
    }
    if (una(`listas-llenadas/${LISTA}/firma`)) {
      firmada = true;
      return hecho();
    }
    if (una('incidencias/5/solucion')) {
      incidencia = { ...INCIDENCIA, estado: 'resuelta', solucion: datos['solucion'] };
      return hecho();
    }
    if (una('locales/1/copia')) return responder({ id: 2, nombre: datos['nombre'] }, 201);
    if (una('franquicias/invitaciones')) {
      return responder({ codigo: 'ABCD-EFGH', vence_en: '2027-01-07T15:00:00+00:00' }, 201);
    }
    if (una('mi-marca/invitacion')) {
      return responder({
        marca: 'Marca de prueba',
        regalia_bp: 500,
        marketing_bp: 200,
        desde: '2027-01-01',
        vence_en: '2027-01-07T15:00:00+00:00',
      });
    }
    if (una('mi-marca')) {
      marca = {
        nombre: 'Marca de prueba',
        comparte_reportes: datos['comparte_reportes'],
        unida_en: '2026-12-30T15:00:00+00:00',
        desde: '2027-01-01',
        regalia_bp: 500,
        marketing_bp: 200,
        carta_numero: null,
        carta_adoptada_en: null,
      };
      return hecho();
    }
    return undefined;
  };
}
