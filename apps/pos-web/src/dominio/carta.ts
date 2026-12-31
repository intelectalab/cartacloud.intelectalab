import { elegirPrecio } from '@cartacloud/dominio-ts';
import type {
  GrupoDeModificadores,
  GrupoDeProducto,
  ListaDePrecio,
  Modificador,
  ModificadorElegido,
  Precio,
} from '../datos/tipos';

export function precioVigente(
  { productoId, canal, localId }: { productoId: number; canal: string; localId: number },
  listas: readonly ListaDePrecio[],
  precios: readonly Precio[],
  ahora: number,
): number | null {
  const vigentes = listas.flatMap((lista) => {
    const [vigente] = precios
      .filter(
        (precio) =>
          precio.listaPrecioId === lista.id &&
          precio.productoId === productoId &&
          Date.parse(precio.vigenteDesde) <= ahora,
      )
      .sort((a, b) => Date.parse(b.vigenteDesde) - Date.parse(a.vigenteDesde));
    return vigente
      ? [
          {
            listaId: lista.id,
            localId: lista.localId,
            canal: lista.canal,
            precioCent: vigente.precioCent,
          },
        ]
      : [];
  });
  return elegirPrecio(localId, canal, vigentes)?.precioCent ?? null;
}

export interface GrupoConOpciones extends GrupoDeModificadores {
  opciones: Modificador[];
}

export function gruposDelProducto(
  productoId: number,
  relaciones: readonly GrupoDeProducto[],
  grupos: readonly GrupoDeModificadores[],
  modificadores: readonly Modificador[],
): GrupoConOpciones[] {
  return relaciones
    .filter((relacion) => relacion.productoId === productoId)
    .sort((a, b) => a.orden - b.orden)
    .flatMap(({ grupoId }) => grupos.filter(({ id }) => id === grupoId))
    .map((grupo) => ({
      ...grupo,
      opciones: modificadores.filter(({ grupoId }) => grupoId === grupo.id),
    }));
}

export const grupoCompleto = (
  { opciones, minimo, maximo }: GrupoConOpciones,
  elegidos: readonly number[],
): boolean => {
  const cantidad = opciones.filter(({ id }) => elegidos.includes(id)).length;
  return cantidad >= minimo && cantidad <= maximo;
};

export function elegirOpciones(
  grupos: readonly GrupoConOpciones[],
  elegidos: readonly number[],
): ModificadorElegido[] | null {
  const opciones = grupos
    .flatMap((grupo) => grupo.opciones)
    .filter(({ id }) => elegidos.includes(id));
  if (new Set(elegidos).size !== elegidos.length || opciones.length !== elegidos.length)
    return null;
  if (!grupos.every((grupo) => grupoCompleto(grupo, elegidos))) return null;
  return opciones.map(({ id, nombre, precioCent }) => ({ modificadorId: id, nombre, precioCent }));
}
