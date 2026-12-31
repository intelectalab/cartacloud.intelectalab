import { abrirBase, enTransaccion, guardarAjuste } from '../../src/datos/base';
import { cobrar, type ParteDelCobro } from '../../src/operaciones/cobro';
import { agregarProducto } from '../../src/operaciones/cuentas';
import type { Puesto } from '../../src/operaciones/puesto';
import { abrirTurno } from '../../src/operaciones/turno';
import { PARAMETROS } from '../../src/parametros';
import { CAJERO, maestrosDePrueba, seriesDePrueba } from './datos';

export const TARDE = Date.parse('2026-12-31T18:00:00Z');

export interface PuestoDePrueba extends Puesto {
  nombre: string;
  avanzar: (ms: number) => void;
  poner: (hora: number) => void;
  reabrir: () => Promise<void>;
}

export async function crearPuesto(
  caja = 1,
  { hora = TARDE, conDatos = true }: { hora?: number; conDatos?: boolean } = {},
): Promise<PuestoDePrueba> {
  const nombre = `pos-${crypto.randomUUID()}`;
  let ahora = hora;
  const puesto: PuestoDePrueba = {
    nombre,
    base: await abrirBase(nombre),
    parametros: { ...PARAMETROS },
    ahora: () => ahora,
    avanzar: (ms) => {
      ahora += ms;
    },
    poner: (nueva) => {
      ahora = nueva;
    },
    reabrir: async () => {
      puesto.base.close();
      puesto.base = await abrirBase(nombre);
    },
  };
  if (conDatos) {
    const maestros = await maestrosDePrueba(caja);
    await enTransaccion(puesto.base, async (escritura) => {
      await guardarAjuste(escritura, 'equipo', {
        dispositivoId: crypto.randomUUID(),
        token: `equipo-${String(caja)}`,
        nombre: `Caja ${String(caja)}`,
        modo: 'caja',
        localId: 1,
        cajaId: caja,
      });
      for (const maestro of maestros) await escritura.objectStore('maestros').put(maestro);
      for (const serie of seriesDePrueba(caja)) await escritura.objectStore('series').put(serie);
    });
  }
  return puesto;
}

export async function conTurno(caja = 1, hora = TARDE): Promise<PuestoDePrueba> {
  const puesto = await crearPuesto(caja, { hora });
  await abrirTurno(puesto, CAJERO, 5000);
  return puesto;
}

export const pedir = (puesto: Puesto, productoId = 2, mesaId: number | null = 1) =>
  agregarProducto(puesto, CAJERO, {
    destino: mesaId === null ? { canal: 'mostrador' } : { canal: 'salon', mesaId },
    productoId,
    modificadores: [],
    nota: '',
    cantidad: 1,
  });

export const enEfectivo = (montoCent: number, recibidoCent = montoCent): ParteDelCobro => ({
  tipo: '03',
  cliente: null,
  pagos: [{ forma: 'efectivo', montoCent, esPropina: false }],
  recibidoCent,
});

export async function vender(puesto: Puesto, mesaId: number | null = null) {
  const cuenta = await pedir(puesto, 2, mesaId);
  return cobrar(puesto, CAJERO, { cuentaId: cuenta.id, bolsas: 0, partes: [enEfectivo(800)] });
}

export async function falla(promesa: Promise<unknown>): Promise<string> {
  try {
    await promesa;
  } catch (motivo) {
    return motivo instanceof Error ? motivo.message : 'otro';
  }
  return 'no falló';
}
