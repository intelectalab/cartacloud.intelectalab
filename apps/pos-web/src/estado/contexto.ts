import { createContext, useCallback, useContext, useState, useSyncExternalStore } from 'react';
import { useAvisar } from '../componentes/avisar';
import type { Ambiente, Empresa, Local, Usuario } from '../datos/tipos';
import { mensajeDe } from '../mensajes';
import type { EstadoDelNodo } from '../nodo/enlace';
import type { Puesto } from '../operaciones/puesto';
import type { EstadoDeSincronizacion } from '../sincronizacion/motor';
import type { Foto, Tienda } from './tienda';

export const ContextoDeTienda = createContext<Tienda | null>(null);
export const ContextoDePersona = createContext<Usuario | null>(null);

export function useTienda(): Tienda {
  const tienda = useContext(ContextoDeTienda);
  if (tienda === null) throw new Error('Falta la tienda');
  return tienda;
}

export function useFoto(): Foto {
  const tienda = useTienda();
  const foto = useSyncExternalStore(tienda.escuchar, tienda.leer);
  if (foto === null) throw new Error('La base local todavía no se leyó');
  return foto;
}

export function usePersona(): Usuario {
  const persona = useContext(ContextoDePersona);
  if (persona === null) throw new Error('Nadie ha entrado');
  return persona;
}

export function useSincronizacion(): EstadoDeSincronizacion {
  const { motor } = useTienda();
  return useSyncExternalStore(motor.escuchar, () => motor.estado);
}

export function useNodo(): EstadoDelNodo {
  const { enlace } = useTienda();
  return useSyncExternalStore(enlace.escuchar, () => enlace.estado);
}

export function useAmbientes(): Ambiente[] {
  const { carta, equipo } = useFoto();
  const cajaId = equipo?.cajaId ?? null;
  return carta.ambiente
    .filter((ambiente) => cajaId === null || ambiente.cajaId === cajaId)
    .sort((a, b) => a.orden - b.orden);
}

export function useLugar(): { empresa: Empresa; local: Local } {
  const { carta, equipo } = useFoto();
  const [empresa] = carta.empresa;
  const local = carta.local.find(({ id }) => id === equipo?.localId);
  if (empresa === undefined || local === undefined) throw new Error('Faltan los datos del local');
  return { empresa, local };
}

const CADA_MS = 15_000;
let ahora = Date.now();
const alAvanzar = (oyente: () => void) => {
  const reloj = setInterval(() => {
    ahora = Date.now();
    oyente();
  }, CADA_MS);
  return () => {
    clearInterval(reloj);
  };
};
export const useAhora = (): number => useSyncExternalStore(alAvanzar, () => ahora);

export function useHacer() {
  const tienda = useTienda();
  const avisar = useAvisar();
  const [ocupado, setOcupado] = useState(false);
  const hacer = useCallback(
    async <T>(
      trabajo: (puesto: Puesto) => Promise<T>,
      alFallar?: (motivo: unknown) => boolean,
    ): Promise<T | undefined> => {
      setOcupado(true);
      try {
        return await tienda.hacer(trabajo);
      } catch (motivo) {
        if (!alFallar?.(motivo)) avisar('mal', mensajeDe(motivo));
        return undefined;
      } finally {
        setOcupado(false);
      }
    },
    [tienda, avisar],
  );
  return { hacer, ocupado };
}
