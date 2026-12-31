import {
  openDB,
  type DBSchema,
  type IDBPDatabase,
  type IDBPObjectStore,
  type IDBPTransaction,
  type StoreNames,
} from 'idb';
import type {
  Ajustes,
  Autorizacion,
  Comprobante,
  Cuenta,
  IntentosDePin,
  Maestro,
  Movimiento,
  Operacion,
  Rechazo,
  Serie,
  Turno,
} from './tipos';

interface Esquema extends DBSchema {
  ajustes: { key: string; value: Ajustes[keyof Ajustes] };
  maestros: { key: [string, string]; value: Maestro; indexes: { entidad: string } };
  series: { key: [string, string]; value: Serie };
  turnos: { key: string; value: Turno; indexes: { estado: string } };
  movimientos: { key: string; value: Movimiento; indexes: { turno: string } };
  cuentas: { key: string; value: Cuenta; indexes: { estado: string; turno: string } };
  comprobantes: {
    key: string;
    value: Comprobante;
    indexes: { numero: [string, string, number]; cuenta: string };
  };
  autorizaciones: { key: string; value: Autorizacion };
  cola: { key: number; value: Operacion; indexes: { uuid: string } };
  rechazos: { key: string; value: Rechazo };
  intentos: { key: number; value: IntentosDePin };
}

const ALMACENES = [
  'ajustes',
  'maestros',
  'series',
  'turnos',
  'movimientos',
  'cuentas',
  'comprobantes',
  'autorizaciones',
  'cola',
  'rechazos',
  'intentos',
] as const;
type Almacen = (typeof ALMACENES)[number];

export type Base = IDBPDatabase<Esquema>;
export type Escritura = IDBPTransaction<Esquema, Almacen[], 'readwrite'>;

const VERSION = 3;

const CAMPOS_NUEVOS = {
  operacionUuid: null,
  anulacion: null,
  nodo: null,
  anuladas: [],
  platosAnulados: [],
  autorizaciones: [],
  cupones: [],
};
const CAMPOS_DE_LINEA = {
  cortesia: null,
  tanda: null,
  parteDe: null,
  autorizaciones: [],
  componentes: [],
};

function crearAlmacenes(base: Base): void {
  base.createObjectStore('ajustes');
  base
    .createObjectStore('maestros', { keyPath: ['entidad', 'clave'] })
    .createIndex('entidad', 'entidad');
  base.createObjectStore('series', { keyPath: ['tipo', 'serie'] });
  base.createObjectStore('turnos', { keyPath: 'id' }).createIndex('estado', 'estado');
  base.createObjectStore('movimientos', { keyPath: 'id' }).createIndex('turno', 'turnoId');
  const cuentas = base.createObjectStore('cuentas', { keyPath: 'id' });
  cuentas.createIndex('estado', 'estado');
  cuentas.createIndex('turno', 'turnoId');
  const comprobantes = base.createObjectStore('comprobantes', { keyPath: 'id' });
  comprobantes.createIndex('numero', ['tipo', 'serie', 'correlativo'], { unique: true });
  comprobantes.createIndex('cuenta', 'cuentaId');
  base.createObjectStore('autorizaciones', { keyPath: 'id' });
  base
    .createObjectStore('cola', { keyPath: 'secuencia' })
    .createIndex('uuid', 'operacionUuid', { unique: true });
  base.createObjectStore('rechazos', { keyPath: 'operacionUuid' });
  base.createObjectStore('intentos', { keyPath: 'usuarioId' });
}

async function completarCuentas(
  almacen: IDBPObjectStore<Esquema, StoreNames<Esquema>[], 'cuentas', 'versionchange'>,
): Promise<void> {
  for (const cuenta of await almacen.getAll()) {
    await almacen.put({
      ...CAMPOS_NUEVOS,
      ...cuenta,
      lineas: cuenta.lineas.map((linea) => ({ ...CAMPOS_DE_LINEA, ...linea })),
    });
  }
}

export function abrirBase(nombre = 'cartacloud-pos'): Promise<Base> {
  return openDB<Esquema>(nombre, VERSION, {
    upgrade(base, anterior, _nueva, cambio) {
      if (anterior < 1) crearAlmacenes(base);
      else if (anterior < VERSION) {
        void completarCuentas(cambio.objectStore('cuentas'));
        void cambio.objectStore('ajustes').delete('marca');
      }
    },
  });
}

export async function enTransaccion<T>(
  base: Base,
  trabajo: (escritura: Escritura) => Promise<T>,
): Promise<T> {
  const escritura = base.transaction([...ALMACENES], 'readwrite', { durability: 'strict' });
  try {
    const resultado = await trabajo(escritura);
    await escritura.done;
    return resultado;
  } catch (motivo) {
    escritura.done.catch(() => undefined);
    try {
      escritura.abort();
    } catch {
      throw motivo;
    }
    throw motivo;
  }
}

export async function leerAjuste<C extends keyof Ajustes>(
  origen: Base | Escritura,
  clave: C,
): Promise<Ajustes[C] | undefined> {
  const valor = await ('objectStore' in origen
    ? origen.objectStore('ajustes').get(clave)
    : origen.get('ajustes', clave));
  return valor as Ajustes[C] | undefined;
}

export async function guardarAjuste<C extends keyof Ajustes>(
  escritura: Escritura,
  clave: C,
  valor: Ajustes[C],
): Promise<void> {
  await escritura.objectStore('ajustes').put(valor, clave);
}
