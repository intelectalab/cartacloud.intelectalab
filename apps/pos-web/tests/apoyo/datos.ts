import type { Linea, Maestro, Maestros, Serie, Usuario } from '../../src/datos/tipos';

export const PIN = '4826';
const PIN_SAL = 'c2FsLWRlLXBydWViYQ==';
const PIN_ITERACIONES = 1000;

export function linea(cambios: Partial<Linea> = {}): Linea {
  return {
    id: crypto.randomUUID(),
    productoId: 1,
    nombre: 'Lomo saltado',
    precioCent: 3200,
    modificadores: [],
    nota: '',
    cantidadMil: 1000,
    descuento: null,
    cortesia: null,
    afectacionIgv: '10',
    areaPreparacionId: null,
    aplicaIcbper: false,
    agregadoPor: 1,
    agregadoEn: '2026-12-31T18:00:00.000Z',
    enviadoCocinaEn: null,
    tanda: null,
    parteDe: null,
    autorizaciones: [],
    componentes: [],
    ...cambios,
  };
}

const bytesDe = (base64: string) => Uint8Array.from(atob(base64), (letra) => letra.charCodeAt(0));

async function resumirPin(pin: string): Promise<string> {
  const clave = await crypto.subtle.importKey(
    'raw',
    new TextEncoder().encode(pin),
    'PBKDF2',
    false,
    ['deriveBits'],
  );
  const resumen = await crypto.subtle.deriveBits(
    { name: 'PBKDF2', hash: 'SHA-256', salt: bytesDe(PIN_SAL), iterations: PIN_ITERACIONES },
    clave,
    256,
  );
  return btoa(String.fromCharCode(...new Uint8Array(resumen)));
}

const VENDER = [
  'mesa.abrir',
  'pedido.tomar',
  'cuenta.dividir',
  'cuenta.unir',
  'cuenta.transferir',
  'venta.cobrar',
  'turno.abrir',
  'turno.cerrar',
  'caja.movimiento',
  'agotado.marcar',
];
const APROBAR = [
  'descuento.sobre_tope',
  'turno.cerrar_con_faltante',
  'comprobante.anular',
  'cortesia.aplicar',
];

export const CAJERO = 1;
export const SUPERVISOR = 2;
export const MOZO = 3;

export async function maestrosDePrueba(cajaId = 1): Promise<Maestro[]> {
  const pinHash = await resumirPin(PIN);
  const usuario = (id: number, nombre: string, usuarioPos: string, extra: Partial<Usuario>) => ({
    id,
    nombre,
    usuarioPos,
    pinHash,
    pinSal: PIN_SAL,
    pinIteraciones: PIN_ITERACIONES,
    pidePin: true,
    capacidades: VENDER,
    autorizaLoPropio: [],
    topes: { descuentoBp: 1000, cortesiaCent: 0, faltanteCent: 500 },
    ...extra,
  });
  const producto = (id: number, nombre: string, extra: Partial<Maestros['producto']> = {}) => ({
    id,
    categoriaId: 1,
    varianteDeId: null,
    tipo: 'simple' as const,
    nombre,
    descripcion: null,
    afectacionIgv: '10',
    areaPreparacionId: null,
    aplicaIcbper: false,
    ...extra,
  });
  const precio = (id: number, listaPrecioId: number, productoId: number, precioCent: number) => ({
    id,
    listaPrecioId,
    productoId,
    precioCent,
    vigenteDesde: '2026-01-01T00:00:00Z',
  });
  const tasa = (regimen: string, desde: string, hasta: string | null, bp: number) => ({
    regimen,
    vigenteDesde: desde,
    vigenteHasta: hasta,
    tasaBp: bp,
    montoUnidadCent: null,
  });
  const mesa = (id: number, numero: number, ambienteId = 1) => ({
    id,
    ambienteId,
    numero,
    capacidad: 4,
    forma: 'cuadrada' as const,
    posX: 0,
    posY: 0,
  });
  const datos: { [E in keyof Maestros]: Maestros[E][] } = {
    empresa: [
      {
        id: 1,
        ruc: '20123456786',
        razonSocial: 'Sabores del Puerto SAC',
        nombreComercial: 'Sabores del Puerto',
        zonaHoraria: 'America/Lima',
        estadoSuscripcion: 'activa',
      },
    ],
    local: [
      {
        id: 1,
        nombre: 'Miraflores',
        direccion: 'Av. Larco 100',
        horaCorte: '05:00:00',
        recargoConsumoBp: 0,
        recargoTexto: null,
        modoMostrador: false,
        horasSinSubir: 12,
      },
    ],
    caja: [{ id: cajaId, nombre: `Caja ${String(cajaId)}`, orden: cajaId }],
    ambiente: [{ id: 1, nombre: 'Salón', orden: 1, cajaId }],
    mesa: [mesa(1, 1), mesa(2, 2), mesa(3, 3)],
    categoria: [{ id: 1, nombre: 'Fondos', orden: 1 }],
    producto: [
      producto(1, 'Lomo saltado'),
      producto(2, 'Chicha morada'),
      producto(3, 'Arroz con mariscos'),
      producto(4, 'Pan artesanal', { afectacionIgv: '20' }),
      producto(5, 'Sin precio'),
      producto(6, 'Ceviche para llevar', { aplicaIcbper: true }),
    ],
    modificador_grupo: [{ id: 1, nombre: 'Término', minimo: 1, maximo: 1 }],
    modificador: [
      { id: 1, grupoId: 1, nombre: 'Tres cuartos', precioCent: 0 },
      { id: 2, grupoId: 1, nombre: 'Con huevo', precioCent: 300 },
    ],
    producto_modificador_grupo: [{ productoId: 1, grupoId: 1, orden: 1 }],
    combo_componente: [],
    combo_sustituto: [],
    area_preparacion: [],
    impresora: [],
    personalizacion: [],
    ultima_marca: [],
    pedido_del_dia: [],
    nodo_local: [],
    promocion: [],
    cupon: [],
    lista_precio: [
      { id: 1, canal: null, localId: null },
      { id: 2, canal: 'para_llevar', localId: null },
    ],
    precio: [
      precio(1, 1, 1, 3200),
      precio(2, 1, 2, 800),
      precio(3, 1, 3, 4500),
      precio(4, 1, 4, 500),
      precio(5, 1, 6, 3000),
      precio(6, 2, 2, 700),
      { ...precio(7, 1, 2, 900), vigenteDesde: '2027-02-01T05:00:00Z' },
    ],
    agotado: [{ id: 1, productoId: 3 }],
    tasa_impuesto: [
      tasa('restaurante_mype', '2026-01-01', '2026-12-31', 1050),
      tasa('restaurante_mype', '2027-01-01', '2027-12-31', 1500),
      { ...tasa('icbper', '2023-01-01', null, 0), tasaBp: null, montoUnidadCent: 50 },
    ],
    empresa_regimen: [{ regimen: 'restaurante_mype', vigenteDesde: '2026-01-01' }],
    usuario: [
      usuario(CAJERO, 'Rosa Quispe', 'rosa', {}),
      usuario(SUPERVISOR, 'Luis Paredes', 'luis', {
        capacidades: [...VENDER, ...APROBAR],
        autorizaLoPropio: APROBAR,
      }),
      usuario(MOZO, 'Ana Torres', 'ana', { capacidades: ['mesa.abrir', 'pedido.tomar'] }),
    ],
  };
  return Object.entries(datos).flatMap(([entidad, filas]) =>
    filas.map((fila) => ({
      entidad: entidad as keyof Maestros,
      clave: 'id' in fila ? String(fila.id) : crypto.randomUUID(),
      datos: fila,
    })),
  );
}

export const seriesDePrueba = (caja = 1): Serie[] =>
  ['01', '03'].map((tipo) => ({
    tipo,
    serie: `${tipo === '01' ? 'F' : 'B'}00${String(caja)}`,
    ultimoCorrelativo: 0,
    estado: 'activa',
    ultimaEmision: null,
  }));
