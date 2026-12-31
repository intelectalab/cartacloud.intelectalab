import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { listarTodo } from '../recursos/useTodo';
import type { Integrante } from './tipos';

export function useEquipo(local: string | null, version = 0) {
  return usePeticion('personal', JSON.stringify([local, version]), (cliente, senal) =>
    listarTodo<Integrante>(cliente, RUTAS.personal.ruta, { local_id: local }, senal),
  );
}

export const comoOpciones = (equipo: readonly Integrante[]) =>
  equipo.map(({ id, nombre, puesto }) => ({
    valor: String(id),
    nombre,
    ...(puesto === null ? {} : { detalle: puesto }),
  }));
