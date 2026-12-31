import type { Texto } from '@cartacloud/contenido-sitio';

export const clases = (...nombres: (string | false | null | undefined)[]): string =>
  nombres.filter(Boolean).join(' ');

export const hay = (texto: Texto): texto is string => typeof texto === 'string' && texto !== '';

const miles = (texto: string) => texto.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

export function soles(cent: number, conCentimos = true): string {
  const enteros = miles(String(Math.floor(cent / 100)));
  return conCentimos ? `S/ ${enteros}.${String(cent % 100).padStart(2, '0')}` : `S/ ${enteros}`;
}

export const sinTildes = (texto: string): string =>
  texto
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();
