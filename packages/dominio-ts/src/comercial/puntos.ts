import { CalculoInvalido } from '../calculo/calculo-invalido.ts';
import { multiplicar, sumar, verificar } from '../calculo/entero-exacto.ts';
import { cocienteEntero } from '../calculo/redondeo.ts';
import { repartirSegunPesos } from './reparto.ts';

export type TratamientoDelCanje = 'descuento' | 'pago';

export interface CanjeCalculado {
  readonly puntosUsados: number;
  readonly montoCent: number;
  readonly descuentoPorLinea: readonly number[];
  readonly porPagarCent: number;
}

export function puntosPorConsumo(consumoCent: number, centPorPunto: number): number {
  verificar(consumoCent);
  if (centPorPunto <= 0) {
    throw new CalculoInvalido('puntos_invalidos');
  }
  return cocienteEntero(Math.max(0, consumoCent), centPorPunto);
}

export function canjearPuntos(
  puntos: number,
  valorPuntoCent: number,
  lineasCent: readonly number[],
  tratamiento: TratamientoDelCanje,
): CanjeCalculado {
  if (puntos <= 0 || valorPuntoCent <= 0) {
    throw new CalculoInvalido('puntos_invalidos');
  }
  const consumo = sumar(...lineasCent);
  const montoCent = Math.min(multiplicar(puntos, valorPuntoCent), consumo);
  return {
    puntosUsados: cocienteEntero(montoCent + valorPuntoCent - 1, valorPuntoCent),
    montoCent,
    descuentoPorLinea:
      tratamiento === 'descuento'
        ? repartirSegunPesos(montoCent, lineasCent)
        : lineasCent.map(() => 0),
    porPagarCent: consumo - montoCent,
  };
}
