import { describe, expect, it } from 'vitest';
import {
  AA_TEXTO,
  contraste,
  corregir,
  esColor,
  mejorTinta,
  normalizarColor,
} from '../src/marca/contraste';
import { MARCA_DE_FABRICA } from '../src/marca/marca';
import { revisarColores } from '../src/marca/revision';
import { variablesDeMarca } from '../src/marca/variables';

describe('contraste', () => {
  it('da los valores de referencia de WCAG', () => {
    expect(contraste('#000000', '#ffffff')).toBeCloseTo(21, 5);
    expect(contraste('#ffffff', '#ffffff')).toBe(1);
    expect(contraste('#767676', '#ffffff')).toBeCloseTo(4.54, 2);
    expect(contraste('#777777', '#ffffff')).toBeLessThan(AA_TEXTO);
  });

  it('no depende del orden', () => {
    expect(contraste('#1e4c8a', '#f4f6f9')).toBe(contraste('#f4f6f9', '#1e4c8a'));
  });

  it('reconoce colores válidos y los normaliza', () => {
    expect(esColor('#abc')).toBe(true);
    expect(esColor('ABCDEF')).toBe(true);
    expect(esColor('#12345')).toBe(false);
    expect(esColor('rojo')).toBe(false);
    expect(normalizarColor(' ABC ')).toBe('#aabbcc');
  });

  it.each([
    ['#ffd400', '#ffffff'],
    ['#ff8a80', '#ffffff'],
    ['#1e2936', '#18212c'],
    ['#808080', '#7f7f7f'],
    ['#ffffff', '#ffffff'],
    ['#000000', '#000000'],
  ])('corrige %s sobre %s hasta cumplir', (color, fondo) => {
    expect(contraste(corregir(color, fondo, AA_TEXTO), fondo)).toBeGreaterThanOrEqual(AA_TEXTO);
  });

  it('no toca un color que ya cumple', () => {
    expect(corregir('#1e4c8a', '#ffffff', AA_TEXTO)).toBe('#1e4c8a');
  });

  it('elige siempre una tinta legible', () => {
    for (let r = 0; r <= 255; r += 51) {
      for (let g = 0; g <= 255; g += 51) {
        for (let b = 0; b <= 255; b += 51) {
          const fondo = `#${[r, g, b].map((n) => n.toString(16).padStart(2, '0')).join('')}`;
          expect(contraste(mejorTinta(fondo), fondo)).toBeGreaterThanOrEqual(AA_TEXTO);
        }
      }
    }
  });
});

describe('revisión de la marca', () => {
  it('la marca de fábrica cumple en todo', () => {
    expect(revisarColores(MARCA_DE_FABRICA.colores).every(({ cumple }) => cumple)).toBe(true);
  });

  it('propone una versión corregida que sí cumple', () => {
    const colores = { ...MARCA_DE_FABRICA.colores, principal: '#ffd400', acento: '#7fd3ff' };
    const fallas = revisarColores(colores).filter(({ cumple }) => !cumple);
    expect(fallas.map(({ campo }) => campo)).toEqual(['principal', 'acento']);
    const corregidos = { ...colores };
    for (const { campo, propuesta } of fallas) corregidos[campo] = propuesta;
    expect(revisarColores(corregidos).every(({ cumple }) => cumple)).toBe(true);
  });

  it.each(['claro', 'oscuro'] as const)(
    'en %s todo color de marca queda legible aunque el elegido no lo sea',
    (tema) => {
      for (const color of ['#ffffff', '#000000', '#ffd400', '#d20000', '#1e2936']) {
        const v = variablesDeMarca(
          { ...MARCA_DE_FABRICA, colores: { principal: color, acento: color, menu: color } },
          tema,
        );
        expect(contraste(v['--sobre-principal'], v['--principal'])).toBeGreaterThanOrEqual(4.5);
        expect(contraste(v['--acento'], v['--superficie'])).toBeGreaterThanOrEqual(4.5);
        expect(contraste(v['--sobre-menu'], v['--menu'])).toBeGreaterThanOrEqual(4.5);
        expect(contraste(v['--menu-activo-texto'], v['--menu-activo'])).toBeGreaterThanOrEqual(4.5);
        expect(contraste(v['--menu-activo'], v['--menu'])).toBeGreaterThanOrEqual(3);
        expect(contraste(v['--sobre-escena'], v['--escena'])).toBeGreaterThanOrEqual(4.5);
        expect(contraste(v['--detalle'], v['--escena'])).toBeGreaterThanOrEqual(3);
      }
    },
  );
});
