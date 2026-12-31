import { soles } from '@panel/util/formato';

const MILESIMOS_POR_CENTIMO = 1000;

export const aCentimos = (milesimos: number) => Math.round(milesimos / MILESIMOS_POR_CENTIMO);

export const deMilesimos = (milesimos: number) =>
  milesimos > 0 && milesimos < MILESIMOS_POR_CENTIMO
    ? 'Menos de S/ 0.01'
    : soles(aCentimos(milesimos));
