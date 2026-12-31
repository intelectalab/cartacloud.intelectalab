import { multiplicar, sumar } from '../calculo/entero-exacto.ts';
import { cocienteEntero, dividirRedondeando } from '../calculo/redondeo.ts';

const MILESIMAS_POR_UNIDAD = 1000;

export function repartirSegunPesos(montoCent: number, pesos: readonly number[]): number[] {
  const total = sumar(...pesos);
  let acumulado = 0;
  let repartido = 0;
  return pesos.map((peso) => {
    acumulado += peso;
    const hasta = total === 0 ? 0 : cocienteEntero(multiplicar(acumulado, montoCent), total);
    const parte = hasta - repartido;
    repartido = hasta;
    return parte;
  });
}

export function cantidadDelComponente(porComboMil: number, combosMil: number): number {
  return dividirRedondeando(multiplicar(porComboMil, combosMil), MILESIMAS_POR_UNIDAD);
}
