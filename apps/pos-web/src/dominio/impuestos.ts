import type { RegimenDeEmpresa, TasaDeImpuesto } from '../datos/tipos';

export interface TasaAplicable {
  regimen: string;
  tasaBp: number;
}

const rige = (tasa: TasaDeImpuesto, regimen: string, fecha: string): boolean =>
  tasa.regimen === regimen &&
  tasa.vigenteDesde <= fecha &&
  (tasa.vigenteHasta === null || fecha <= tasa.vigenteHasta);

export function tasaVigente(
  fecha: string,
  regimenes: readonly RegimenDeEmpresa[],
  tasas: readonly TasaDeImpuesto[],
): TasaAplicable | null {
  const regimen = regimenes
    .filter(({ vigenteDesde }) => vigenteDesde <= fecha)
    .sort((a, b) => b.vigenteDesde.localeCompare(a.vigenteDesde))[0]?.regimen;
  if (regimen === undefined) return null;
  const tasaBp = tasas.find((tasa) => rige(tasa, regimen, fecha))?.tasaBp ?? null;
  return tasaBp === null ? null : { regimen, tasaBp };
}

export const montoPorBolsa = (fecha: string, tasas: readonly TasaDeImpuesto[]): number | null =>
  tasas.find((tasa) => rige(tasa, 'icbper', fecha))?.montoUnidadCent ?? null;
