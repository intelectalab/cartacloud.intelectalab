export const FILAS_POR_PAGINA = [10, 25, 50, 100] as const;
export type FilasPorPagina = (typeof FILAS_POR_PAGINA)[number];

const CLAVE = 'cartacloud.filas';

export type Recorrido = readonly (string | null)[];
export const INICIO: Recorrido = [null];

export const cursorActual = (recorrido: Recorrido): string | null => recorrido.at(-1) ?? null;
export const avanzar = (recorrido: Recorrido, siguiente: string): Recorrido => [
  ...recorrido,
  siguiente,
];
export const retroceder = (recorrido: Recorrido): Recorrido =>
  recorrido.length > 1 ? recorrido.slice(0, -1) : recorrido;

export function leerFilasPorPagina(): FilasPorPagina {
  const guardadas = Number(localStorage.getItem(CLAVE));
  return FILAS_POR_PAGINA.find((opcion) => opcion === guardadas) ?? FILAS_POR_PAGINA[0];
}

export function guardarFilasPorPagina(filas: FilasPorPagina): void {
  localStorage.setItem(CLAVE, String(filas));
}
