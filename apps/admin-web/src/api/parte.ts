import type { Parametros } from './cliente';
import { usePeticion } from './contexto';
import { RUTAS, type NombreDeRuta } from './rutas';

export const useParteDe = <T>(
  nombre: NombreDeRuta,
  id: number | string,
  parte: string,
  parametros: Parametros = {},
) => {
  const ruta = `${RUTAS[nombre].ruta}/${encodeURIComponent(id)}/${parte}`;
  return usePeticion<T>(nombre, JSON.stringify([ruta, parametros]), (cliente, senal) =>
    cliente.leer<T>(ruta, parametros, senal),
  );
};
