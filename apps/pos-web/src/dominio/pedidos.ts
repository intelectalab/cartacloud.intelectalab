const PEDIDOS_POR_BLOQUE = 999;
const LARGO_DEL_BLOQUE = 1000;
const CAJAS_POR_VUELTA = 100;

export function numeroDePedido(ordenDeCaja: number, cuenta: number): number {
  const vuelta = Math.floor((cuenta - 1) / PEDIDOS_POR_BLOQUE);
  const bloque = ordenDeCaja - 1 + vuelta * CAJAS_POR_VUELTA;
  return bloque * LARGO_DEL_BLOQUE + ((cuenta - 1) % PEDIDOS_POR_BLOQUE) + 1;
}

export function cuentaDelPedido(numero: number): number {
  const vuelta = Math.floor(Math.floor(numero / LARGO_DEL_BLOQUE) / CAJAS_POR_VUELTA);
  return vuelta * PEDIDOS_POR_BLOQUE + (numero % LARGO_DEL_BLOQUE);
}
