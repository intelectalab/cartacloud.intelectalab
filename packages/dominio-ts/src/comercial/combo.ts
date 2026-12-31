import { CalculoInvalido } from '../calculo/calculo-invalido.ts';
import { multiplicar, sumar } from '../calculo/entero-exacto.ts';
import { dividirRedondeando } from '../calculo/redondeo.ts';

const MILESIMAS_POR_UNIDAD = 1000;

export interface ComponenteElegido {
  readonly cantidadMil: number;
  readonly recargoCent: number;
  readonly opcionesCent: readonly number[];
}

export interface PrecioDeCombo {
  readonly precioUnitCent: number;
  readonly extrasCent: number;
}

export function calcularCombo(
  precioCent: number,
  opcionesCent: readonly number[],
  componentes: readonly ComponenteElegido[],
): PrecioDeCombo {
  if (componentes.length === 0) {
    throw new CalculoInvalido('sin_lineas');
  }
  exigirPositivos(precioCent, ...opcionesCent);
  const extrasCent = sumar(...opcionesCent, ...componentes.map(extrasDe));
  return { precioUnitCent: sumar(precioCent, extrasCent), extrasCent };
}

function extrasDe({ cantidadMil, recargoCent, opcionesCent }: ComponenteElegido): number {
  if (cantidadMil <= 0) {
    throw new CalculoInvalido('cantidad_invalida');
  }
  exigirPositivos(recargoCent, ...opcionesCent);
  const opciones = multiplicar(sumar(...opcionesCent), cantidadMil);
  return sumar(recargoCent, dividirRedondeando(opciones, MILESIMAS_POR_UNIDAD));
}

function exigirPositivos(...importes: number[]): void {
  if (importes.some((importe) => importe < 0)) {
    throw new CalculoInvalido('importe_negativo');
  }
}
