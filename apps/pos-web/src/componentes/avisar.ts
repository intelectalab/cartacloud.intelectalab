import { createContext, useContext } from 'react';

export type TipoDeAviso = 'bien' | 'mal' | 'nota';
export type Avisar = (tipo: TipoDeAviso, texto: string) => void;

export const ContextoDeAvisos = createContext<Avisar>(() => undefined);
export const useAvisar = (): Avisar => useContext(ContextoDeAvisos);
