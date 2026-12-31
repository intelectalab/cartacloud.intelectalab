import { createContext, useContext, useSyncExternalStore } from 'react';
import type { AlmacenDeToken } from './token';

export const ContextoDeToken = createContext<AlmacenDeToken | null>(null);

export function useAlmacenDeToken(): AlmacenDeToken {
  const almacen = useContext(ContextoDeToken);
  if (almacen === null) throw new Error('Falta el almacén de la sesión');
  return almacen;
}

export function useToken(): string | null {
  const { alCambiar, leer } = useAlmacenDeToken();
  return useSyncExternalStore(alCambiar, leer);
}
