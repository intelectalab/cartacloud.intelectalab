import { describe, expect, it } from 'vitest';
import {
  agregar,
  alternarOpcion,
  conPlatos,
  consumoDe,
  grupoIncompleto,
  leerGuardado,
  type Linea,
} from '../src/pedido';
import { LOMO } from './ejemplos';

const linea = (cambios: Partial<Linea> = {}): Linea => ({
  producto_id: 1,
  cantidad: 1,
  opciones: [11],
  nota: '',
  ...cambios,
});

describe('pedido', () => {
  it('junta los platos iguales aunque las opciones lleguen en otro orden', () => {
    const uno = agregar([], linea({ opciones: [21, 11] }));
    expect(agregar(uno, linea({ opciones: [11, 21], cantidad: 2 }))).toEqual([
      linea({ opciones: [11, 21], cantidad: 3 }),
    ]);
    expect(agregar(uno, linea({ opciones: [11, 21], nota: 'Sin sal' }))).toHaveLength(2);
  });

  it('suma las opciones por cada unidad', () => {
    expect(consumoDe(conPlatos([linea({ opciones: [11, 21], cantidad: 2 })], [LOMO]))).toBe(7600);
  });

  it('no cobra lo que ya no está en la carta ni con una opción retirada', () => {
    expect(consumoDe(conPlatos([linea()], []))).toBe(0);
    const [con] = conPlatos([linea({ opciones: [11, 99] })], [LOMO]);
    expect(con?.plato).toBeUndefined();
  });

  it('respeta el mínimo y el máximo de cada grupo', () => {
    const [termino, extras] = LOMO.grupos;
    if (!termino || !extras) throw new Error('Faltan grupos');
    expect(grupoIncompleto(LOMO, [])?.nombre).toBe('Término');
    expect(alternarOpcion(termino, 12, [11, 21])).toEqual([21, 12]);
    expect(alternarOpcion(termino, 11, [11])).toEqual([11]);
    expect(alternarOpcion(extras, 23, [21, 22])).toEqual([21, 22]);
  });

  it('ignora un pedido guardado que no se entiende', () => {
    sessionStorage.setItem('uno', '{malo');
    sessionStorage.setItem('dos', '[{"producto_id":"x"}]');
    expect([leerGuardado('uno'), leerGuardado('dos')]).toEqual([[], []]);
  });
});
