import { contiene } from '../../util/texto';

export type Valor = string | number | null | undefined;

export interface Orden<T> {
  valor: (fila: T) => Valor;
  ascendente: boolean;
}

interface Pedido<T> {
  buscar: string;
  textoDe: (fila: T) => string;
  filtro: (fila: T) => boolean;
  orden: Orden<T> | null;
  pagina: number;
  porPagina: number;
}

const enEspanol = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });
const vacio = (valor: Valor): valor is null | undefined | '' =>
  valor === null || valor === undefined || valor === '';

function comparar<T>({ valor, ascendente }: Orden<T>, a: T, b: T): number {
  const [uno, otro] = [valor(a), valor(b)];
  if (vacio(uno) || vacio(otro)) return Number(vacio(uno)) - Number(vacio(otro));
  const diferencia =
    typeof uno === 'number' && typeof otro === 'number'
      ? uno - otro
      : enEspanol.compare(String(uno), String(otro));
  return ascendente ? diferencia : -diferencia;
}

export function procesarFilas<T>(filas: readonly T[], pedido: Pedido<T>) {
  const { buscar, textoDe, filtro, orden, porPagina } = pedido;
  const halladas = filas.filter((fila) => filtro(fila) && contiene(textoDe(fila), buscar));
  if (orden !== null) halladas.sort((a, b) => comparar(orden, a, b));
  const paginas = Math.max(1, Math.ceil(halladas.length / porPagina));
  const pagina = Math.min(pedido.pagina, paginas - 1);
  const inicio = pagina * porPagina;
  return {
    visibles: halladas.slice(inicio, inicio + porPagina),
    total: halladas.length,
    paginas,
    pagina,
  };
}
