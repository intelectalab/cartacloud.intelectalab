import { CalculoInvalido } from './calculo-invalido.ts';
import { verificar } from './entero-exacto.ts';
import { cocienteEntero } from './redondeo.ts';

export function dividirEnPartes(totalCent: number, partes: number): number[] {
  verificar(totalCent);
  verificar(partes);
  if (partes < 2 || totalCent < partes) {
    throw new CalculoInvalido('partes_invalidas');
  }

  const parte = cocienteEntero(totalCent, partes);
  return [...Array<number>(partes - 1).fill(parte), parte + (totalCent % partes)];
}
