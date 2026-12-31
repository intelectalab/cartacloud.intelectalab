import { enTransaccion } from '../../src/datos/base';
import type { Maestros } from '../../src/datos/tipos';
import type { PuestoDePrueba } from './puesto';

export const COMBO = 20;

export const conCombo = (puesto: PuestoDePrueba, areaDelLomo: number | null = null) =>
  enTransaccion(puesto.base, async (escritura) => {
    const maestros = escritura.objectStore('maestros');
    const poner = <E extends keyof Maestros>(entidad: E, clave: string, datos: Maestros[E]) =>
      maestros.put({ entidad, clave, datos });
    const producto = (await maestros.get(['producto', '1']))?.datos as Maestros['producto'];
    await poner('producto', String(COMBO), {
      ...producto,
      id: COMBO,
      nombre: 'Combo criollo',
      tipo: 'combo',
      areaPreparacionId: areaDelLomo,
    });
    for (const [id, cantidadMil] of [
      [1, 1000],
      [2, 2000],
    ] as const) {
      const datos = { id, comboId: COMBO, productoId: id, cantidadMil, orden: id };
      await poner('combo_componente', String(id), datos);
    }
    await poner('combo_sustituto', 'pan', { componenteId: 2, productoId: 4, recargoCent: 200 });
    await poner('precio', '90', {
      id: 90,
      listaPrecioId: 1,
      productoId: COMBO,
      precioCent: 3900,
      vigenteDesde: '2026-01-01T00:00:00Z',
    });
  });
