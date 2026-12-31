import { readFileSync } from 'node:fs';
import { expect, it } from 'vitest';
import { calcularLinea } from '../src/index.ts';
import {
  resolver,
  resolverComprobante,
  type CasoDeCalculo,
  type EntradaDeComprobante,
  type LineaDeCaso,
  type Resultado,
} from './adaptador-de-casos.ts';

type CasoDelArchivo = CasoDeCalculo & { id: string; descripcion: string } & Partial<
    Record<'esperado' | 'rechazo', unknown>
  >;

const LIMITE = Number.MAX_SAFE_INTEGER;
const ruta = new URL('../../casos-calculo/casos-calculo.json', import.meta.url);
const COMERCIALES = ['combo', 'despliegue_de_combo', 'promociones', 'puntos', 'canje'];
const casos = (JSON.parse(readFileSync(ruta, 'utf8')) as { casos: CasoDelArchivo[] }).casos.filter(
  ({ operacion }) => !COMERCIALES.includes(operacion),
);

const linea: LineaDeCaso = {
  precio_unit_cent: 2100,
  cantidad_mil: 1000,
  descuento_cent: 0,
  afectacion_igv: '10',
  tasa_bp: 1050,
};
const comprobante: EntradaDeComprobante = {
  lineas: [linea],
  bolsas: 0,
  icbper_monto_cent: 0,
  recargo: null,
};

function resolverCon(cambio: Partial<EntradaDeComprobante>): Resultado {
  return resolver({ operacion: 'comprobante', entrada: { ...comprobante, ...cambio } });
}

function resolverLinea(cambio: Partial<LineaDeCaso>): Resultado {
  return resolverCon({ lineas: [{ ...linea, ...cambio }] });
}

it('lee los 52 casos', () => {
  expect(new Set(casos.map(({ id }) => id)).size).toBe(52);
});

it.each(casos)('$id da el resultado esperado', (caso) => {
  const { esperado, rechazo } = caso;
  expect(resolver(caso)).toStrictEqual(rechazo === undefined ? { esperado } : { rechazo });
});

it.each(
  casos.flatMap((caso) =>
    caso.operacion === 'comprobante' && caso.esperado !== undefined ? [caso] : [],
  ),
)('$id cuadra cada línea y el total', ({ entrada }) => {
  const { lineas, totales } = resolverComprobante(entrada);
  let suma = totales.total_icbper_cent + totales.total_recargo_cent;
  for (const { total_cent, valor_venta_cent, igv_cent } of lineas) {
    expect(valor_venta_cent + igv_cent).toBe(total_cent);
    suma += total_cent;
  }
  expect(suma).toBe(totales.importe_total_cent);
});

it('informa el primer error según el orden acordado', () => {
  const mala = { precio_unit_cent: -1, cantidad_mil: 0, tasa_bp: 0 };
  expect(resolverLinea({ ...mala, afectacion_igv: '40' })).toEqual({
    rechazo: 'afectacion_desconocida',
  });
  expect(resolverLinea(mala)).toEqual({ rechazo: 'cantidad_invalida' });
  expect(resolverLinea({ ...mala, cantidad_mil: 1000 })).toEqual({ rechazo: 'importe_negativo' });
});

it.each<[string, Partial<LineaDeCaso>, string]>([
  ['cantidad negativa', { cantidad_mil: -1 }, 'cantidad_invalida'],
  ['descuento negativo', { descuento_cent: -1 }, 'importe_negativo'],
  ['tasa negativa', { tasa_bp: -1 }, 'tasa_invalida'],
  ['exonerada con tasa', { afectacion_igv: '20' }, 'tasa_invalida'],
  ['inafecta con tasa', { afectacion_igv: '30' }, 'tasa_invalida'],
  [
    'entero demasiado grande antes que afectación',
    { precio_unit_cent: LIMITE + 1, afectacion_igv: '40' },
    'fuera_de_rango',
  ],
  ['entero negativo demasiado grande', { tasa_bp: -LIMITE - 1 }, 'fuera_de_rango'],
])('rechaza una línea con %s', (_, cambio, rechazo) => {
  expect(resolverLinea(cambio)).toEqual({ rechazo });
});

it.each<[string, Partial<EntradaDeComprobante>, string]>([
  ['sin líneas antes que bolsas', { lineas: [], bolsas: -1 }, 'sin_lineas'],
  ['bolsas negativas antes que la línea', { bolsas: -1 }, 'importe_negativo'],
  ['monto por bolsa negativo', { icbper_monto_cent: -1 }, 'importe_negativo'],
  ['recargo negativo', { recargo: { base: 'con_igv', bp: -1 } }, 'importe_negativo'],
  ['bolsas fuera de rango', { bolsas: LIMITE + 1 }, 'fuera_de_rango'],
  ['bolsas con decimales', { bolsas: 1.5 }, 'fuera_de_rango'],
  ['solo la línea', {}, 'cantidad_invalida'],
])('rechaza un comprobante con %s', (_, cambio, rechazo) => {
  expect(resolverCon({ lineas: [{ ...linea, cantidad_mil: 0 }], ...cambio })).toEqual({ rechazo });
});

it('rechaza un total que supera el límite', () => {
  const lineas = [
    { ...linea, precio_unit_cent: LIMITE, cantidad_mil: 1, afectacion_igv: '20', tasa_bp: 0 },
  ];
  const entrada = { lineas, bolsas: 1, icbper_monto_cent: LIMITE };
  expect(resolverCon(entrada)).toEqual({ rechazo: 'fuera_de_rango' });
  expect(resolverCon({ ...entrada, bolsas: 0 })).toHaveProperty('esperado');
});

it.each([
  [100, 1, 'partes_invalidas'],
  [-100, 2, 'partes_invalidas'],
  [LIMITE + 1, 2, 'fuera_de_rango'],
  [100, 2.5, 'fuera_de_rango'],
])('rechaza dividir %s en %s', (total_cent, partes, rechazo) => {
  expect(resolver({ operacion: 'division', entrada: { total_cent, partes } })).toEqual({ rechazo });
});

it.each([21.5, Number.NaN, Number.POSITIVE_INFINITY])('rechaza el precio %s', (precio) => {
  expect(() =>
    calcularLinea({
      precioUnitCent: precio,
      cantidadMil: 1000,
      descuentoCent: 0,
      afectacionIgv: '10',
      tasaBp: 1050,
    }),
  ).toThrow(expect.objectContaining({ codigo: 'fuera_de_rango' }));
});
