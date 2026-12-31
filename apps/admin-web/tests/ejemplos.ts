import { crearCliente } from '../src/api/cliente';
import { RUTAS, type NombreDeRuta } from '../src/api/rutas';
import { crearAlmacenDeToken } from '../src/acceso/token';
import { crearAccesoDePrueba, SESION } from './accesoDePrueba';
import { AJUSTES_DE_CANALES, canalesDePrueba } from './canalesDePrueba';
import { crearCartaDePrueba } from './cartaDePrueba';
import { comercialDePrueba } from './comercialDePrueba';
import { eventosDePrueba } from './eventosDePrueba';
import { crearCadenaDePrueba } from './cadenaDePrueba';
import { crearGestionDePrueba } from './gestionDePrueba';
import { crearInsumosDePrueba } from './insumosDePrueba';
import { crearPersonalDePrueba } from './personalDePrueba';

export interface Peticion {
  metodo: string;
  ruta: string;
  parametros: Record<string, string>;
  cuerpo: unknown;
  clave: string | null;
}

export const INSUMOS = Array.from({ length: 23 }, (_, i) => ({
  id: i + 1,
  nombre: i === 0 ? 'Ají amarillo' : `Insumo de prueba ${String(i + 1)}`,
  unidad_compra: 'kg',
  unidad_consumo: 'g',
  factor_conversion: 1000,
  modo_descarga: i % 3 === 0 ? 'conteo' : 'receta',
  stock_minimo_mil: 1500 * (i + 1),
  es_preparacion: false,
  activo: i !== 2,
}));

export const COMPROBANTES = [
  'aceptado',
  'rechazado',
  'observado',
  'enviado',
  'emitido',
  'baja',
].map((estado, i) => ({
  id: `00000000-0000-4000-8000-00000000000${String(i)}`,
  tipo: i % 2 === 0 ? '03' : '01',
  numero: `${i % 2 === 0 ? 'B' : 'F'}001-0000000${String(i + 1)}`,
  emitido_en: `2026-12-2${String(i)}T18:3${String(i)}:00-05:00`,
  estado,
  regimen_igv: 'restaurante_mype',
  total_gravado_cent: 10000 * (i + 1),
  total_igv_cent: 1050 * (i + 1),
  total_icbper_cent: 0,
  total_recargo_cent: 0,
  importe_total_cent: 11050 * (i + 1),
  total_exonerado_cent: 0,
  total_inafecto_cent: 0,
  local_id: 1,
  local: 'Local de prueba A',
  venta_id: '00000000-0000-4000-9000-000000000001',
  serie: i % 2 === 0 ? 'B001' : 'F001',
  cliente_tipo_doc: i % 2 === 0 ? null : '6',
  cliente_num_doc: i % 2 === 0 ? null : '20131312955',
  cliente_nombre: i % 2 === 0 ? null : 'Cliente de prueba S.A.',
  cliente_direccion: null,
  motivo_nota: null,
  emisor: {
    ruc: '20111111111',
    razon_social: 'Empresa de prueba S.A.C.',
    nombre_comercial: null,
    direccion: 'Av. Uno 123',
  },
  lineas: [
    {
      orden: 1,
      descripcion: 'Lomo saltado',
      cantidad_mil: 2000,
      precio_unit_cent: 5525 * (i + 1),
      valor_venta_cent: 10000 * (i + 1),
      igv_cent: 1050 * (i + 1),
      icbper_bolsas: null,
    },
  ],
  que_paso: 'Qué pasó con el envío.',
  que_hacer: estado === 'rechazado' ? 'Qué hacer ahora.' : null,
  envios:
    estado === 'rechazado'
      ? [
          {
            intento: 1,
            enviado_en: '2026-12-21T20:00:00Z',
            resultado: 'rechazado',
            codigo_sunat: '2329',
            mensaje: 'La fecha no es correcta',
          },
        ]
      : [],
  resumen: null,
  baja: null,
  modifica: null,
  reemplaza_a: null,
  notas: [],
  tiene_xml: estado !== 'emitido',
  tiene_constancia: false,
  qr: '20111111111|01|F001|2|10.50|110.50|2026-12-21|6|20131312955|',
  valor_resumen: null,
  puede: {
    nota: estado === 'aceptado',
    baja: estado === 'aceptado',
    factura: estado === 'aceptado',
    reenvio: false,
    emitir_de_nuevo: estado === 'rechazado',
  },
}));

export const PLATOS = [
  ['Plato A', 1842, 1102, 'caballo_de_batalla'],
  ['Plato B', 604, 1919, 'estrella'],
  ['Plato C', 412, 3636, 'estrella'],
  ['Plato D', 188, 4316, 'rompecabezas'],
  ['Plato E', 124, 2958, 'rompecabezas'],
  ['Plato F', 1104, 738, 'caballo_de_batalla'],
  ['Plato G', 96, 331, 'perro'],
  ['Plato H', 284, 666, 'perro'],
].map(([nombre, unidades, unidad, cuadrante], i) => ({
  producto_id: i + 1,
  nombre,
  unidades_mil: Number(unidades) * 1000,
  contribucion_unit_cent: unidad,
  contribucion_total_cent: Number(unidades) * Number(unidad),
  cuadrante,
}));

const RESPUESTAS: Record<string, unknown> = {
  '/v1/comprobantes/resumen': {
    total: 8,
    por_estado: { emitido: 1, enviado: 1, aceptado: 3, observado: 1, rechazado: 1, baja: 1 },
  },
  '/v1/configuracion/sunat': {
    ambiente: null,
    situacion: 'sin_datos',
    ruc: '20111111111',
    pendientes: 3,
    detenidos: 0,
    atrasados: 0,
    credencial: null,
  },
  '/v1/reportes/resumen': {
    venta_neta_cent: 1284550,
    anterior: { desde: '2026-12-01', hasta: '2026-12-14', venta_neta_cent: 1027640 },
    cuentas: 214,
    ve_costos: true,
    costo_insumos_bp: 3120,
    venta_sin_costo_cent: 45000,
    meta_insumos_bp: 3100,
    costo_laboral_bp: null,
    meta_laboral_bp: null,
    cajas_abiertas: 3,
    por_hora: [180, 320, 540, 1480, 2210, 1690, 720, 310, 460, 980, 1760, 2095, 1410, 520].map(
      (soles, i) => ({
        hora: 10 + i,
        venta_neta_cent: soles * 100,
        cuentas: Math.ceil(soles / 60),
      }),
    ),
    platos: PLATOS.slice(0, 6).map(({ producto_id, nombre, ...plato }) => ({
      producto_id,
      nombre,
      contribucion_cent: plato.contribucion_total_cent,
      unidades_mil: plato.unidades_mil,
    })),
  },
  '/v1/reportes/ventas': {
    venta_neta_cent: 1284550,
    cuentas: 214,
    ticket_promedio_cent: 6003,
    anterior: { desde: '2026-12-01', hasta: '2026-12-14', venta_neta_cent: 1027640 },
    items_por_cuenta_mil: 2840,
    recargo_cent: 96200,
    promedio_por_dia_cent: 1545143,
    por_dia: [812, 940, 1105, 1290, 1875, 2410, 2130, 860, 905, 1180, 1340, 1960, 2580, 2245].map(
      (soles, i) => ({
        dia: `2026-12-${String(i + 15)}`,
        venta_neta_cent: soles * 1000,
        cuentas: Math.ceil(soles / 6),
        ticket_promedio_cent: 6000,
        frente_al_promedio_bp: Math.round((soles / 1545.143 - 1) * 1000) * 10,
      }),
    ),
    por_hora: [
      { hora: 12, venta_neta_cent: 684550, cuentas: 114 },
      { hora: 13, venta_neta_cent: 600000, cuentas: 100 },
    ],
    por_plato: [
      { producto_id: 1, nombre: 'Lomo saltado', unidades_mil: 120000, venta_neta_cent: 900000 },
      { producto_id: 2, nombre: 'Chicha morada', unidades_mil: 60000, venta_neta_cent: 384550 },
    ],
    por_persona: [
      {
        usuario_id: 1,
        nombre: 'Persona A',
        venta_neta_cent: 1284550,
        cuentas: 214,
        ticket_promedio_cent: 6003,
      },
    ],
    por_canal: [
      { nombre: 'Salón', venta_neta_cent: 742000 },
      { nombre: 'Delivery propio', venta_neta_cent: 248500 },
      { nombre: 'Para llevar', venta_neta_cent: 171050 },
      { nombre: 'Marketplaces', venta_neta_cent: 123000 },
    ],
  },
  '/v1/reportes/formas-pago': {
    cobrado_cent: 1419000,
    propina_cent: 5000,
    cortesia_cent: 0,
    datos: [
      { nombre: 'Tarjeta', importe_cent: 584000 },
      { nombre: 'Yape', importe_cent: 391000 },
      { nombre: 'Efectivo', importe_cent: 268000 },
      { nombre: 'Plin', importe_cent: 112000 },
      { nombre: 'Transferencia', importe_cent: 64000 },
    ],
  },
  '/v1/reportes/causas-anulacion': {
    pedidos: 640,
    antes_de_enviar: 9,
    despues_de_enviar: 5,
    errores_de_comanda: 3,
    errores_de_comanda_bp: 48,
    cuentas_anuladas: 1,
    merma_de_servicio_cent: 4850,
    ve_costos: true,
    causas: [
      { causa: 'cliente_cambio', nombre: 'Cambio', antes_de_enviar: 9, despues_de_enviar: 2 },
      { causa: 'error_comanda', nombre: 'Error', antes_de_enviar: 0, despues_de_enviar: 3 },
    ],
  },
  '/v1/reportes/red': {
    venta_neta_cent: 2000000,
    ve_costos: true,
    locales: [
      ['Local de prueba A', 1500000, 6100, 3120, 1875, 9000],
      ['Local de prueba B', 500000, 4800, null, null, null],
    ].map(([nombre, venta, ticket, insumos, laboral, auditoria], i) => ({
      local_id: i + 1,
      nombre,
      venta_neta_cent: venta,
      cuentas: 100,
      ticket_promedio_cent: ticket,
      costo_insumos_bp: insumos,
      costo_laboral_bp: laboral,
      auditoria_bp: auditoria,
      meta_insumos_bp: null,
    })),
  },
  '/v1/pronostico': {
    estado: 'listo',
    dias_que_faltan: 0,
    dias: [
      {
        fecha: '2027-01-01',
        venta_neta_cent: 123400,
        cuentas: 20,
        feriado: 'Año Nuevo',
        feriado_sin_comparacion: true,
        franjas: [{ hora: 13, venta_neta_cent: 123400, cuentas: 20 }],
      },
    ],
  },
  '/v1/anomalias': {
    estado: 'listo',
    datos: [
      {
        id: 7,
        tipo: 'venta_baja',
        severidad: 'alerta',
        dia: '2026-12-28',
        valor: 50000,
        habitual: 120000,
        vista: false,
      },
    ],
  },
  '/v1/resumen-diario': {
    dia: '2026-12-30',
    estado: 'listo',
    texto: 'Vendiste S/ 1,234.00 sin IGV en 20 cuentas.',
    redactado_por: 'plantilla',
    cifras: {},
  },
  '/v1/reportes/impacto': {
    estado: 'comparable',
    dias_de_base: 30,
    dias_medidos: 30,
    indicadores: [
      { clave: 'toma_de_pedido', base: 960, ahora: 600 },
      { clave: 'errores_de_comanda', base: 150, ahora: 180 },
      { clave: 'items_por_cuenta', base: 1500, ahora: 1800 },
      { clave: 'cierre_de_caja', base: null, ahora: null },
      { clave: 'merma_de_almacen', base: 667, ahora: 100 },
    ],
  },
  '/v1/avisos': {
    datos: [
      {
        tipo: 'stock_negativo',
        local_id: 1,
        local: 'Local de prueba A',
        cantidad: 4,
        nombres: ['Ají', 'Arroz', 'Pollo'],
      },
      {
        tipo: 'comprobante_rechazado',
        local_id: 2,
        local: 'Local de prueba B',
        cantidad: 1,
        nombres: ['B001-00000007'],
      },
    ],
  },
  '/v1/reportes/ingenieria-menu': {
    categorias: [{ id: 1, nombre: 'Fondos' }],
    umbral_unidades_mil: 407400,
    umbral_contribucion_cent: 1433,
    platos: PLATOS,
  },
  '/v1/reportes/anulaciones': {
    aviso: 'Una desviación es una pregunta, no una acusación.',
    tasa_local_bp: 215,
    personas: [
      ['Persona A', 'Mozo', 310, 160, -55],
      ['Persona B', 'Moza', 260, 120, -95],
      ['Persona C', 'Mozo', 290, 470, 255],
    ].map(([nombre, rol, antes, despues, desviacion], i) => ({
      usuario_id: i + 1,
      nombre,
      rol,
      antes_de_enviar_bp: antes,
      despues_de_enviar_bp: despues,
      desviacion_bp: desviacion,
    })),
  },
  '/v1/reportes/pasivo-tarjetas-regalo': {
    saldo_total_cent: 684000,
    saldo_vencido_cent: 5000,
    por_antiguedad: [
      { tramo: 'Menos de 30 días', saldo_cent: 312000, tarjetas: 19 },
      { tramo: '30 a 90 días', saldo_cent: 248000, tarjetas: 14 },
      { tramo: 'Más de 90 días', saldo_cent: 124000, tarjetas: 8 },
    ],
  },
  '/v1/tasas-impuesto': {
    regimen: 'restaurante_mype',
    igv_tasa_bp: 1050,
    icbper_monto_cent: 50,
    vigente_desde: '2026-01-01',
    vigente_hasta: '2026-12-31',
    regimenes: [{ regimen: 'restaurante_mype', vigente_desde: '2026-01-01' }],
  },
  '/v1/configuracion/metas': {
    meta_laboral_bp: 1900,
    meta_insumos_bp: 3100,
    factor_popularidad_bp: 7000,
    horas_sin_subir: 24,
  },
  '/v1/configuracion/empresa': { razon_social: 'Empresa de prueba', nombre_comercial: null },
  '/v1/configuracion/canales': AJUSTES_DE_CANALES,
  '/v1/configuracion/recargo': { recargo_consumo_bp: 0, recargo_texto: null },
  '/v1/configuracion/ayuda': { ayuda_encendida: true },
  '/v1/suscripcion': { ruc: '20123456789', plan: 'local', estado_suscripcion: 'activa' },
  ...Object.fromEntries(
    ['marca', 'colores', 'portal', 'legales', 'mensajes', 'documentos', 'vocabulario'].map(
      (seccion) => [`/v1/personalizacion/${seccion}`, {}],
    ),
  ),
  '/v1/configuracion/alerta-precio': { alerta_precio_bp: 1500 },
};

const LISTAS: Record<string, readonly Record<string, unknown>[]> = {
  '/v1/insumos': INSUMOS,
  '/v1/comprobantes': COMPROBANTES,
  '/v1/comprobantes/por-atender': COMPROBANTES.slice(1, 4).map((uno, i) => ({
    ...uno,
    mensaje: null,
    que_paso: [
      'SUNAT no lo aceptó: para SUNAT este comprobante no existe.',
      'SUNAT lo aceptó con una observación. El comprobante es válido.',
      'SUNAT lo recibió y todavía no responde.',
    ][i],
    que_hacer: [
      'Corrige el dato que indica SUNAT y emite uno nuevo desde la venta. Ese número no se vuelve a usar.',
      'Lee la observación y corrige ese dato para los siguientes.',
      null,
    ][i],
  })),
  '/v1/locales': [{ id: 1, nombre: 'Local de prueba A', tipo: 'restaurante', activo: true }],
  '/v1/cajas': [{ id: 1, nombre: 'Caja de prueba', activa: true }],
  '/v1/equipos': [],
  '/v1/equipos-salon': [],
  '/v1/nodos': [],
  '/v1/ambientes': [{ id: 1, nombre: 'Terraza', caja_id: 1, activo: true }],
  '/v1/mesas': [{ id: 1, numero: 4, ambiente: 'Terraza', capacidad: 4, activa: true }],
  '/v1/impresoras': [{ id: 1, nombre: 'Barra', ip: '192.168.1.50', activa: true }],
  '/v1/auditoria': [
    ['configuracion.archivar', 'mesa'],
    ['precio.crear', 'precio'],
  ].map(([accion, objeto_tipo], i) => ({
    id: i + 1,
    creado_en: '2026-12-30T15:00:00+00:00',
    accion,
    objeto_tipo,
    persona: 'Persona de prueba',
    local: null,
  })),
};

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });

const problema = (estado: number, codigo: string, detalle: string, extra = {}) =>
  responder({ title: 'No se pudo completar', status: estado, codigo, detalle, ...extra }, estado);

export function apiDePrueba(
  intervenir: (peticion: Peticion) => Response | undefined = () => undefined,
  { sesion = SESION, conSesion = true } = {},
) {
  const peticiones: Peticion[] = [];
  const almacen = crearAlmacenDeToken(sessionStorage);
  if (conSesion) almacen.guardar('token-de-prueba');
  const acceso = crearAccesoDePrueba(sesion);
  const carta = crearCartaDePrueba();
  const personal = crearPersonalDePrueba();
  const insumos = crearInsumosDePrueba();
  const gestion = crearGestionDePrueba();
  const cadena = crearCadenaDePrueba();
  const cliente = crearCliente({
    base: '',
    obtenerToken: almacen.leer,
    alPerderSesion: almacen.olvidar,
    buscar: (direccion, opciones) => {
      const { pathname, searchParams } = new URL(direccion, 'http://prueba.test');
      const peticion: Peticion = {
        metodo: opciones.method ?? 'GET',
        ruta: pathname,
        parametros: Object.fromEntries(searchParams),
        cuerpo: typeof opciones.body === 'string' ? JSON.parse(opciones.body) : undefined,
        clave: new Headers(opciones.headers).get('Idempotency-Key'),
      };
      peticiones.push(peticion);
      const intervenida =
        intervenir(peticion) ??
        acceso(peticion) ??
        gestion(peticion) ??
        cadena(peticion) ??
        insumos(peticion) ??
        comercialDePrueba(peticion) ??
        carta(peticion) ??
        personal(peticion) ??
        canalesDePrueba(peticion) ??
        eventosDePrueba(peticion);
      if (intervenida) return Promise.resolve(intervenida);
      if (peticion.metodo !== 'GET') return Promise.resolve(responder({ id: 99 }, 201));

      const lista = LISTAS[pathname];
      if (lista) {
        const { q = '', estado, cursor = '0', limite = '50' } = peticion.parametros;
        const halladas = lista.filter(
          (fila) =>
            String(fila['nombre']).toLowerCase().includes(q.toLowerCase()) &&
            (estado === undefined || fila['estado'] === estado),
        );
        const fin = Number(cursor) + Number(limite);
        return Promise.resolve(
          responder({
            datos: halladas.slice(Number(cursor), fin),
            siguiente_cursor: fin < halladas.length ? String(fin) : null,
          }),
        );
      }
      const [, base = '', id = ''] = /^(.*)\/([^/]+)$/.exec(pathname) ?? [];
      const fila = LISTAS[base]?.find((posible) => String(posible['id']) === id);
      const cuerpo = RESPUESTAS[pathname] ?? fila;
      return Promise.resolve(
        cuerpo === undefined
          ? problema(404, 'no_encontrado', 'No encontramos lo que buscas.')
          : responder(cuerpo),
      );
    },
  });
  return { cliente, almacen, peticiones };
}

export const TODAS_LAS_RUTAS = new Set(Object.keys(RUTAS) as NombreDeRuta[]);
