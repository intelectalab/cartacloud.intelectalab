import { usePeticion } from '../api/contexto';
import type { Parametros } from '../api/cliente';
import { RUTAS, type NombreDeRuta } from '../api/rutas';
import { useTodo } from '../recursos/useTodo';
import type { Insumo } from './tipos';

export function useConsultaSi<T>(
  condicion: boolean,
  nombre: NombreDeRuta,
  parametros: Parametros = {},
) {
  return usePeticion<T | null>(nombre, JSON.stringify([condicion, parametros]), (cliente, senal) =>
    condicion ? cliente.leer<T>(RUTAS[nombre].ruta, parametros, senal) : Promise.resolve(null),
  );
}

export function useInsumos(version = 0) {
  const consulta = useTodo('insumos', {}, version);
  const insumos = (consulta.tipo === 'lista' ? consulta.datos : []) as Insumo[];
  return { consulta, activos: insumos.filter(({ activo }) => activo) };
}
