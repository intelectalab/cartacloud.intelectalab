import { CalculoInvalido } from './calculo-invalido.ts';
import { multiplicar, sumar, verificar } from './entero-exacto.ts';
import {
  calcularLinea,
  type AfectacionIgv,
  type LineaCalculada,
  type LineaPorCalcular,
} from './linea.ts';
import { dividirRedondeando } from './redondeo.ts';

const PUNTOS_BASICOS_POR_ENTERO = 10000;

export type BaseDeRecargo = 'con_igv' | 'sin_igv';

export interface Recargo {
  readonly base: BaseDeRecargo;
  readonly bp: number;
}

export interface ComprobantePorCalcular {
  readonly lineas: readonly LineaPorCalcular[];
  readonly bolsas: number;
  readonly icbperMontoCent: number;
  readonly recargo: Recargo | null;
}

export interface ComprobanteCalculado {
  readonly lineas: readonly LineaCalculada[];
  readonly totalGravadoCent: number;
  readonly totalExoneradoCent: number;
  readonly totalInafectoCent: number;
  readonly totalIgvCent: number;
  readonly totalIcbperCent: number;
  readonly totalRecargoCent: number;
  readonly importeTotalCent: number;
}

export function calcularComprobante(comprobante: ComprobantePorCalcular): ComprobanteCalculado {
  validar(comprobante);
  const lineas = comprobante.lineas.map(calcularLinea);

  const consumo = sumar(...lineas.map(({ totalCent }) => totalCent));
  const totalIgvCent = sumar(...lineas.map(({ igvCent }) => igvCent));
  const totalIcbperCent = multiplicar(comprobante.bolsas, comprobante.icbperMontoCent);
  const totalRecargoCent = calcularRecargo(comprobante.recargo, {
    con_igv: consumo,
    sin_igv: consumo - totalIgvCent,
  });

  return {
    lineas,
    totalGravadoCent: valorVentaPor('10', lineas),
    totalExoneradoCent: valorVentaPor('20', lineas),
    totalInafectoCent: valorVentaPor('30', lineas),
    totalIgvCent,
    totalIcbperCent,
    totalRecargoCent,
    importeTotalCent: sumar(consumo, totalIcbperCent, totalRecargoCent),
  };
}

function validar({ lineas, bolsas, icbperMontoCent, recargo }: ComprobantePorCalcular): void {
  if (lineas.length === 0) {
    throw new CalculoInvalido('sin_lineas');
  }

  const valores = [bolsas, icbperMontoCent, recargo?.bp ?? 0];
  valores.forEach(verificar);
  if (valores.some((valor) => valor < 0)) {
    throw new CalculoInvalido('importe_negativo');
  }
}

function calcularRecargo(recargo: Recargo | null, bases: Record<BaseDeRecargo, number>): number {
  return recargo === null
    ? 0
    : dividirRedondeando(multiplicar(bases[recargo.base], recargo.bp), PUNTOS_BASICOS_POR_ENTERO);
}

function valorVentaPor(buscada: AfectacionIgv, lineas: readonly LineaCalculada[]): number {
  return sumar(
    ...lineas.map(({ afectacion, valorVentaCent }) =>
      afectacion === buscada ? valorVentaCent : 0,
    ),
  );
}
