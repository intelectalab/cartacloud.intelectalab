import type { DatosDelSitio, Publicacion } from '@cartacloud/contenido-sitio';
import { createContext, useContext } from 'react';

export type Carga = DatosDelSitio | 'cargando' | 'error';

export interface Sitio {
  datos: DatosDelSitio;
  pedirDemo: () => void;
}

export const ContextoDelSitio = createContext<Sitio | null>(null);

export function useSitio(): Sitio {
  const sitio = useContext(ContextoDelSitio);
  if (sitio === null) throw new Error('Falta el contenido del sitio');
  return sitio;
}

export async function traer<T>(ruta: string): Promise<T | null> {
  const respuesta = await fetch(ruta, { headers: { Accept: 'application/json' } });
  if (respuesta.status === 404) return null;
  if (!respuesta.ok) throw new Error(ruta);
  return (await respuesta.json()) as T;
}

export const traerSitio = () => traer<DatosDelSitio>('/v1/sitio');
export const traerArticulo = (ruta: string) => traer<Publicacion>(`/v1/sitio/articulos${ruta}`);
