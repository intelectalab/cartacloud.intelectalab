export function cocienteEntero(numerador: number, divisor: number): number {
  return (numerador - (numerador % divisor)) / divisor;
}

export function dividirRedondeando(numerador: number, divisor: number): number {
  const resto = numerador % divisor;
  const cociente = cocienteEntero(numerador, divisor);
  return resto >= divisor - resto ? cociente + 1 : cociente;
}
