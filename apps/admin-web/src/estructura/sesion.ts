import { createContext, useContext } from 'react';
import { permite } from '../acceso/pantallasPermitidas';

export interface Local {
  id: string;
  nombre: string;
  horaCorte: string;
}

export interface Sesion {
  id: number;
  nombre: string;
  correo: string;
  segundoFactor: boolean;
  rol: string | null;
  capacidades: ReadonlySet<string>;
  capacidadesDeEmpresa: ReadonlySet<string>;
  todaLaEmpresa: boolean;
  locales: readonly Local[];
  ayudaEncendida: boolean;
  recargar: () => void;
}

export const ContextoDeSesion = createContext<Sesion | null>(null);

export function useSesion(): Sesion {
  const sesion = useContext(ContextoDeSesion);
  if (sesion === null) throw new Error('Falta la sesión');
  return sesion;
}

export const puedeVer = (sesion: Sesion, pantalla: string): boolean =>
  permite(sesion.capacidades, pantalla, sesion.capacidadesDeEmpresa);
