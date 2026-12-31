import { createContext, useContext } from 'react';

export const ContextoDeAyuda = createContext<(() => void) | null>(null);

export const useAbrirAyuda = (): (() => void) | null => useContext(ContextoDeAyuda);
