import { describe, expect, it } from 'vitest';
import { procesarFilas } from '../src/componentes/tabla/filas';
import {
  avanzar,
  cursorActual,
  INICIO,
  retroceder,
  leerFilasPorPagina,
  guardarFilasPorPagina,
} from '../src/componentes/tabla/paginas';

const filas = [
  { nombre: 'Yuca', stock: 28 },
  { nombre: 'Ají amarillo', stock: 12 },
  { nombre: 'Papa blanca', stock: 210 },
  { nombre: 'Aceite', stock: null },
  { nombre: 'Ñame', stock: 9 },
];
const base = {
  buscar: '',
  textoDe: (f: (typeof filas)[number]) => f.nombre,
  filtro: () => true,
  orden: null,
  pagina: 0,
  porPagina: 10,
};
const nombres = (r: { visibles: typeof filas }) => r.visibles.map(({ nombre }) => nombre);

describe('filas de una lista completa', () => {
  it('busca sin tildes', () => {
    expect(nombres(procesarFilas(filas, { ...base, buscar: 'aji' }))).toEqual(['Ají amarillo']);
  });

  it('ordena texto en español y deja lo vacío al final en ambos sentidos', () => {
    const porNombre = { valor: (f: (typeof filas)[number]) => f.nombre, ascendente: true };
    expect(nombres(procesarFilas(filas, { ...base, orden: porNombre }))).toEqual([
      'Aceite',
      'Ají amarillo',
      'Ñame',
      'Papa blanca',
      'Yuca',
    ]);
    const porStock = { valor: (f: (typeof filas)[number]) => f.stock, ascendente: true };
    expect(nombres(procesarFilas(filas, { ...base, orden: porStock })).at(-1)).toBe('Aceite');
    const alReves = procesarFilas(filas, { ...base, orden: { ...porStock, ascendente: false } });
    expect(nombres(alReves)).toEqual(['Papa blanca', 'Yuca', 'Ají amarillo', 'Ñame', 'Aceite']);
  });

  it('filtra, cuenta y pagina', () => {
    const r = procesarFilas(filas, { ...base, porPagina: 2, pagina: 1 });
    expect(nombres(r)).toEqual(['Papa blanca', 'Aceite']);
    expect(r).toMatchObject({ total: 5, paginas: 3, pagina: 1 });
    expect(procesarFilas(filas, { ...base, filtro: (f) => f.stock === 9 }).total).toBe(1);
  });

  it('vuelve a la última página si la pedida ya no existe', () => {
    expect(procesarFilas(filas, { ...base, porPagina: 2, pagina: 9 }).pagina).toBe(2);
    expect(procesarFilas([], { ...base, pagina: 3 })).toMatchObject({ pagina: 0, paginas: 1 });
  });

  it('no altera la lista original', () => {
    const copia = [...filas];
    procesarFilas(filas, { ...base, orden: { valor: (f) => f.nombre, ascendente: true } });
    expect(filas).toEqual(copia);
  });
});

describe('páginas por cursor', () => {
  it('avanza y retrocede por los cursores ya vistos', () => {
    const segunda = avanzar(INICIO, 'c1');
    const tercera = avanzar(segunda, 'c2');
    expect([INICIO, segunda, tercera].map(cursorActual)).toEqual([null, 'c1', 'c2']);
    expect(cursorActual(retroceder(tercera))).toBe('c1');
    expect(cursorActual(retroceder(INICIO))).toBe(null);
  });

  it('recuerda las filas elegidas e ignora valores extraños', () => {
    expect(leerFilasPorPagina()).toBe(10);
    guardarFilasPorPagina(50);
    expect(leerFilasPorPagina()).toBe(50);
    localStorage.setItem('cartacloud.filas', '9999');
    expect(leerFilasPorPagina()).toBe(10);
  });
});
