import { describe, expect, it } from 'vitest';
import {
  aBorrador,
  aEntero,
  deEntero,
  desdeBorrador,
  errorDelCampo,
  type DefinicionDeCampo,
} from '../src/formulario/campos';

describe('decimales sin pérdida', () => {
  it.each([
    ['1.5', 3, 1500],
    ['0,07', 2, 7],
    ['19', 2, 1900],
    ['1234567.89', 2, 123456789],
    ['4.35', 2, 435],
    ['1.005', 3, 1005],
    ['.5', 2, 50],
  ])('%s con %i decimales es %i', (texto, decimales, esperado) => {
    expect(aEntero(texto, decimales)).toBe(esperado);
  });

  it.each(['', 'abc', '1.234', '-1', '1.2.3', '1e3', '99999999999999999999'])(
    'rechaza "%s"',
    (texto) => {
      expect(aEntero(texto, 2)).toBeNull();
    },
  );

  it('vuelve al mismo texto', () => {
    expect(deEntero(1050, 2)).toBe('10.5');
    expect(deEntero(7, 2)).toBe('0.07');
    expect(deEntero(120000, 3)).toBe('120');
  });
});

const campos: DefinicionDeCampo[] = [
  { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true, maximo: 10 },
  { clave: 'stock_minimo_mil', etiqueta: 'Mínimo', tipo: 'decimal', decimales: 3 },
  { clave: 'personas', etiqueta: 'Personas', tipo: 'entero', minimo: 1, maximo: 500 },
  { clave: 'activo', etiqueta: 'Activo', tipo: 'interruptor' },
  { clave: 'categoria_id', etiqueta: 'Categoría', tipo: 'relacion', recurso: 'categorias' },
  { clave: 'fecha', etiqueta: 'Fecha', tipo: 'fecha_hora' },
];

describe('formularios', () => {
  it('convierte un registro en borrador y de vuelta sin cambiarlo', () => {
    const registro = {
      nombre: 'Papa',
      stock_minimo_mil: 1500,
      personas: 40,
      activo: true,
      categoria_id: 7,
      fecha: '2026-12-05T20:30:00-05:00',
    };
    expect(desdeBorrador(campos, aBorrador(campos, registro))).toEqual({
      valores: registro,
      errores: {},
    });
  });

  it('presenta en hora de Lima una fecha que llega en UTC', () => {
    expect(aBorrador(campos, { fecha: '2026-12-06T01:30:00Z' })['fecha']).toBe('2026-12-05T20:30');
  });

  it('lo vacío y opcional se envía como nulo', () => {
    const { valores, errores } = desdeBorrador(campos, {
      ...aBorrador(campos, {}),
      nombre: ' Papa ',
    });
    expect(errores).toEqual({});
    expect(valores).toMatchObject({
      nombre: 'Papa',
      stock_minimo_mil: null,
      personas: null,
      activo: false,
      categoria_id: null,
    });
  });

  it('dice qué falta o no cumple', () => {
    const { errores } = desdeBorrador(campos, {
      nombre: '  ',
      stock_minimo_mil: 'mucho',
      personas: '501',
      activo: false,
      categoria_id: '',
      fecha: '2026-12-05T',
    });
    expect(Object.keys(errores)).toEqual(['nombre', 'stock_minimo_mil', 'personas', 'fecha']);
    expect(errores['personas']).toContain('500');
  });
});

it('encuentra el error que llega con la ruta completa del dato', () => {
  const llegados = { 'regla.hora_hasta': 'a', 'componentes.0.producto_id': 'b', nombre: 'c' };
  expect(errorDelCampo(llegados, 'hora_hasta')).toBe('a');
  expect(errorDelCampo(llegados, 'componentes')).toBe('b');
  expect(errorDelCampo(llegados, 'nombre')).toBe('c');
  expect(errorDelCampo(llegados, 'hora')).toBeUndefined();
});
