import { useMemo } from 'react';
import type { Cliente, Parametros } from '../api/cliente';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { nombreDe, RECURSOS, type Fila, type NombreDeRecurso } from './recursos';

const LIMITE = 200;

export async function listarTodo<T>(
  cliente: Cliente,
  ruta: string,
  parametros: Parametros,
  senal: AbortSignal,
): Promise<T[]> {
  const filas: T[] = [];
  let cursor: string | null = null;
  do {
    const pagina: { datos: T[]; siguienteCursor: string | null } = await cliente.listar<T>(
      ruta,
      parametros,
      { cursor, limite: LIMITE },
      senal,
    );
    filas.push(...pagina.datos);
    cursor = pagina.siguienteCursor;
  } while (cursor !== null);
  return filas;
}

export function useTodo(nombre: NombreDeRecurso, parametros: Parametros = {}, version = 0) {
  const { ruta } = RECURSOS[nombre];
  return usePeticion(ruta, JSON.stringify([parametros, version]), (cliente, senal) =>
    listarTodo<Fila>(cliente, RUTAS[ruta].ruta, parametros, senal),
  );
}

export function useNombres(
  nombre: NombreDeRecurso,
  parametros: Parametros = {},
): ReadonlyMap<string, string> {
  const consulta = useTodo(nombre, parametros);
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  return useMemo(
    () => new Map(datos?.map((fila) => [String(fila.id), nombreDe(RECURSOS[nombre], fila)])),
    [datos, nombre],
  );
}
