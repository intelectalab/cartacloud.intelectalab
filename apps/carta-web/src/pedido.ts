import type { Grupo, Opcion, Plato } from './tipos';

export interface Linea {
  producto_id: number;
  cantidad: number;
  opciones: number[];
  nota: string;
}

export const MAXIMO_POR_LINEA = 50;

const mismaLinea = (una: Linea, otra: Linea): boolean =>
  una.producto_id === otra.producto_id &&
  una.nota === otra.nota &&
  una.opciones.join() === otra.opciones.join();

export function agregar(lineas: readonly Linea[], nueva: Linea): Linea[] {
  const ordenada = { ...nueva, opciones: [...nueva.opciones].sort((a, b) => a - b) };
  const igual = lineas.find((linea) => mismaLinea(linea, ordenada));
  if (igual === undefined) return [...lineas, ordenada];
  return lineas.map((linea) =>
    linea === igual
      ? { ...linea, cantidad: Math.min(MAXIMO_POR_LINEA, linea.cantidad + ordenada.cantidad) }
      : linea,
  );
}

export function cambiarCantidad(lineas: readonly Linea[], cual: number, cantidad: number): Linea[] {
  return lineas
    .map((linea, i) => (i === cual ? { ...linea, cantidad } : linea))
    .filter(({ cantidad: queda }) => queda > 0);
}

export const opcionesDe = (plato: Plato, elegidas: readonly number[]): Opcion[] =>
  plato.grupos.flatMap(({ opciones }) => opciones).filter(({ id }) => elegidas.includes(id));

export const precioDe = (plato: Plato, elegidas: readonly number[]): number =>
  (plato.precio_cent ?? 0) +
  opcionesDe(plato, elegidas).reduce((suma, { precio_cent }) => suma + precio_cent, 0);

const cuantas = ({ opciones }: Grupo, elegidas: readonly number[]): number =>
  opciones.filter(({ id }) => elegidas.includes(id)).length;

export const grupoIncompleto = (plato: Plato, elegidas: readonly number[]): Grupo | undefined =>
  plato.grupos.find((grupo) => cuantas(grupo, elegidas) < grupo.minimo);

export function alternarOpcion(grupo: Grupo, id: number, elegidas: readonly number[]): number[] {
  if (elegidas.includes(id)) {
    const obligatoria = grupo.maximo === 1 && grupo.minimo === 1;
    return obligatoria ? [...elegidas] : elegidas.filter((una) => una !== id);
  }
  if (grupo.maximo === 1) {
    const delGrupo = grupo.opciones.map((opcion) => opcion.id);
    return [...elegidas.filter((una) => !delGrupo.includes(una)), id];
  }
  return cuantas(grupo, elegidas) < grupo.maximo ? [...elegidas, id] : [...elegidas];
}

export interface LineaConPlato {
  linea: Linea;
  plato: Plato | undefined;
  totalCent: number;
}

export function conPlatos(lineas: readonly Linea[], platos: readonly Plato[]): LineaConPlato[] {
  return lineas.map((linea) => {
    const plato = platos.find(({ id }) => id === linea.producto_id);
    const vigente =
      plato?.precio_cent != null &&
      opcionesDe(plato, linea.opciones).length === linea.opciones.length &&
      grupoIncompleto(plato, linea.opciones) === undefined
        ? plato
        : undefined;
    return {
      linea,
      plato: vigente,
      totalCent: vigente ? precioDe(vigente, linea.opciones) * linea.cantidad : 0,
    };
  });
}

export const consumoDe = (lineas: readonly LineaConPlato[]): number =>
  lineas.reduce((suma, { totalCent }) => suma + totalCent, 0);

const esLinea = (valor: unknown): valor is Linea => {
  const una = valor as Partial<Linea> | null;
  return (
    typeof una === 'object' &&
    una !== null &&
    Number.isInteger(una.producto_id) &&
    Number.isInteger(una.cantidad) &&
    Array.isArray(una.opciones) &&
    typeof una.nota === 'string'
  );
};

export function leerGuardado(clave: string): Linea[] {
  try {
    const guardado: unknown = JSON.parse(sessionStorage.getItem(clave) ?? '[]');
    return Array.isArray(guardado) ? guardado.filter(esLinea) : [];
  } catch {
    return [];
  }
}
