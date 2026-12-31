import { numero, soles } from '../util/formato';

const MILESIMAS_DE_CENTIMO = 1000;

export const conUnidad = (cantidadMil: number, unidad: string | null): string =>
  unidad === null ? numero(cantidadMil) : `${numero(cantidadMil)} ${unidad}`;

export const conSigno = (cantidadMil: number, unidad: string): string =>
  `${cantidadMil > 0 ? '+' : ''}${conUnidad(cantidadMil, unidad)}`;

export function costoFino(milesimos: number): string {
  const centimos = Math.trunc(milesimos / MILESIMAS_DE_CENTIMO);
  const resto = String(Math.abs(milesimos % MILESIMAS_DE_CENTIMO))
    .padStart(3, '0')
    .replace(/0+$/, '');
  const signo = milesimos < 0 && centimos === 0 ? '-' : '';
  return `${signo}${soles(centimos)}${resto}`;
}

export const costoEnSoles = (milesimos: number): string =>
  soles(Math.round(milesimos / MILESIMAS_DE_CENTIMO));
