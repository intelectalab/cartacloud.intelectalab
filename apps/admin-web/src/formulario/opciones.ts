import { aEntero } from './campos';

export interface OpcionEscrita {
  nombre: string;
  precio: string;
}

export const OPCION_VACIA: OpcionEscrita = { nombre: '', precio: '' };
const MAXIMO_CENT = 100000000;

export const leerEscritas = (texto: string): OpcionEscrita[] =>
  texto === '' ? [OPCION_VACIA] : (JSON.parse(texto) as OpcionEscrita[]);

export function comoModificadores(
  texto: string,
): { valor: { nombre: string; precio_cent: number }[] } | { error: string } {
  const escritas = leerEscritas(texto).filter(
    ({ nombre, precio }) => nombre.trim() !== '' || precio.trim() !== '',
  );
  if (escritas.length === 0) return { error: 'Escribe al menos una opción.' };
  const valor = [];
  for (const { nombre, precio } of escritas) {
    if (nombre.trim() === '') return { error: 'Escribe el nombre de cada opción.' };
    const cent = precio.trim() === '' ? 0 : aEntero(precio, 2);
    if (cent === null || cent > MAXIMO_CENT) {
      return { error: `Revisa el precio de ${nombre.trim()}.` };
    }
    valor.push({ nombre: nombre.trim(), precio_cent: cent });
  }
  return { valor };
}
