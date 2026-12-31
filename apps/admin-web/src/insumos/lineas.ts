import { aEntero, deEntero } from '../formulario/campos';
import type { Insumo } from './tipos';

export interface CampoDeLinea {
  clave: string;
  etiqueta: (insumo: Insumo | undefined) => string;
  decimales: 2 | 3;
  unidad: (insumo: Insumo | undefined) => string;
  desdeCero?: boolean;
  maximo?: number;
  inicial?: string;
}

export type Linea = Record<string, string>;

export const lineaVacia = (campos: readonly CampoDeLinea[]): Linea => ({
  insumo_id: '',
  ...Object.fromEntries(campos.map(({ clave, inicial = '' }) => [clave, inicial])),
});

export const comoLinea = (
  campos: readonly CampoDeLinea[],
  registro: Record<string, unknown>,
): Linea => ({
  insumo_id: String(registro['insumo_id']),
  ...Object.fromEntries(
    campos.map(({ clave, decimales }) => [clave, deEntero(Number(registro[clave]), decimales)]),
  ),
});

export type LineasLeidas =
  | { filas: Record<string, number>[]; error?: never }
  | { error: { linea: number; texto: string }; filas?: never };

export function leerLineas(
  campos: readonly CampoDeLinea[],
  lineas: readonly Linea[],
  insumos: readonly Insumo[],
): LineasLeidas {
  const filas: Record<string, number>[] = [];
  const vistos = new Set<string>();
  for (const [linea, escrita] of lineas.entries()) {
    const id = escrita['insumo_id'] ?? '';
    if (id === '') return { error: { linea, texto: 'Elige el insumo.' } };
    if (vistos.has(id)) return { error: { linea, texto: 'Este insumo ya está en la lista.' } };
    vistos.add(id);
    const insumo = insumos.find((uno) => String(uno.id) === id);
    const fila: Record<string, number> = { insumo_id: Number(id) };
    for (const { clave, etiqueta, decimales, desdeCero, maximo } of campos) {
      const nombre = etiqueta(insumo);
      const texto = (escrita[clave] ?? '').trim();
      const valor = texto === '' ? null : aEntero(texto, decimales);
      if (texto === '') return { error: { linea, texto: `Completa: ${nombre}.` } };
      if (valor === null) {
        return {
          error: {
            linea,
            texto: `${nombre}: escribe un número con hasta ${String(decimales)} decimales.`,
          },
        };
      }
      if (valor === 0 && !desdeCero) {
        return { error: { linea, texto: `${nombre}: escribe un número mayor que cero.` } };
      }
      if (maximo !== undefined && valor > maximo) {
        return {
          error: { linea, texto: `${nombre}: escribe ${deEntero(maximo, decimales)} o menos.` },
        };
      }
      fila[clave] = valor;
    }
    filas.push(fila);
  }
  return { filas };
}
