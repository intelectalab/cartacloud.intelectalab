import { CalculoInvalido } from './calculo-invalido.ts';

export function verificar(valor: number): number {
  if (!Number.isSafeInteger(valor)) {
    throw new CalculoInvalido('fuera_de_rango');
  }
  return valor;
}

export function multiplicar(a: number, b: number): number {
  return verificar(verificar(a) * verificar(b));
}

export function sumar(...valores: number[]): number {
  return valores.reduce((suma, valor) => verificar(suma + verificar(valor)), 0);
}
