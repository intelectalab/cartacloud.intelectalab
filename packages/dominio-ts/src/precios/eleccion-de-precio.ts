export interface PrecioDeLista {
  readonly listaId: number;
  readonly localId: number | null;
  readonly canal: string | null;
  readonly precioCent: number;
}

const sirvePara = (precio: PrecioDeLista, localId: number, canal: string): boolean =>
  (precio.localId ?? localId) === localId && (precio.canal ?? canal) === canal;

const detalle = ({ localId, canal }: PrecioDeLista): number =>
  (localId === null ? 0 : 2) + (canal === null ? 0 : 1);

export function elegirPrecio(
  localId: number,
  canal: string,
  vigentes: readonly PrecioDeLista[],
): PrecioDeLista | null {
  let elegido: PrecioDeLista | null = null;
  for (const precio of vigentes) {
    if (
      sirvePara(precio, localId, canal) &&
      (elegido === null || detalle(precio) > detalle(elegido))
    ) {
      elegido = precio;
    }
  }
  return elegido;
}
