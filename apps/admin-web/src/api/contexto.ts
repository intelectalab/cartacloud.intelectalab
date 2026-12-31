import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useEffectEvent,
  useMemo,
  useState,
} from 'react';
import type { Cliente, Parametros } from './cliente';
import { ClaveDeOperacion } from './operacion';
import { ProblemaDeApi, respuestaInesperada } from './problema';
import { RUTAS, type NombreDeRuta } from './rutas';

export interface Api {
  cliente: Cliente;
  listas: ReadonlySet<NombreDeRuta>;
}

export const ContextoDeApi = createContext<Api | null>(null);

export function useApi(): Api {
  const api = useContext(ContextoDeApi);
  if (api === null) throw new Error('Falta el proveedor de datos');
  return api;
}

export function useRutaLista(nombre: NombreDeRuta): boolean {
  return useApi().listas.has(nombre);
}

export type Consulta<T> =
  | { tipo: 'sin_ruta' }
  | { tipo: 'cargando' }
  | { tipo: 'error'; problema: ProblemaDeApi; reintentar: () => void }
  | { tipo: 'lista'; datos: T; recargar: () => void };

type Resultado<T> = { pedido: string; intento: number } & (
  { datos: T; problema?: never } | { problema: ProblemaDeApi; datos?: never }
);

export const comoProblema = (motivo: unknown): ProblemaDeApi =>
  motivo instanceof ProblemaDeApi ? motivo : respuestaInesperada(0);

export function usePeticion<T>(
  nombre: NombreDeRuta,
  pedido: string,
  pedir: (cliente: Cliente, senal: AbortSignal) => Promise<T>,
): Consulta<T> {
  const { cliente, listas } = useApi();
  const disponible = listas.has(nombre);
  const [intento, setIntento] = useState(0);
  const [resultado, setResultado] = useState<Resultado<T> | null>(null);
  const actual = `${nombre}:${pedido}`;

  const alPedir = useEffectEvent(pedir);

  useEffect(() => {
    if (!disponible) return;
    const control = new AbortController();
    alPedir(cliente, control.signal).then(
      (datos) => {
        if (!control.signal.aborted) setResultado({ pedido: actual, intento, datos });
      },
      (motivo: unknown) => {
        if (!control.signal.aborted)
          setResultado({ pedido: actual, intento, problema: comoProblema(motivo) });
      },
    );
    return () => {
      control.abort();
    };
  }, [actual, cliente, disponible, intento]);

  const repetir = useCallback(() => {
    setIntento((anterior) => anterior + 1);
  }, []);

  if (!disponible) return { tipo: 'sin_ruta' };
  if (resultado?.pedido !== actual) return { tipo: 'cargando' };
  if (resultado.problema !== undefined) {
    if (resultado.intento !== intento) return { tipo: 'cargando' };
    return { tipo: 'error', problema: resultado.problema, reintentar: repetir };
  }
  return { tipo: 'lista', datos: resultado.datos, recargar: repetir };
}

export function useConsulta<T>(
  nombre: NombreDeRuta,
  parametros: Parametros = {},
  id?: string,
): Consulta<T> {
  const ruta = `${RUTAS[nombre].ruta}${id === undefined ? '' : `/${encodeURIComponent(id)}`}`;
  return usePeticion<T>(nombre, JSON.stringify([ruta, parametros]), (cliente, senal) =>
    cliente.leer<T>(ruta, parametros, senal),
  );
}

interface Hecho {
  respuesta: unknown;
}

export function useEnvio() {
  const { cliente } = useApi();
  const clave = useMemo(() => new ClaveDeOperacion(), []);
  const [enviando, setEnviando] = useState(false);
  const [problema, setProblema] = useState<ProblemaDeApi | null>(null);

  const enviar = useCallback(
    async (
      metodo: 'crear' | 'modificar',
      ruta: string,
      cuerpo: unknown,
      alFallar?: (problema: ProblemaDeApi) => void,
    ): Promise<Hecho | null> => {
      setEnviando(true);
      setProblema(null);
      try {
        const respuesta = await (metodo === 'crear'
          ? cliente.crear(ruta, cuerpo, clave.para(ruta, cuerpo))
          : cliente.modificar(ruta, cuerpo));
        clave.terminar();
        return { respuesta };
      } catch (motivo) {
        const encontrado = comoProblema(motivo);
        setProblema(encontrado);
        alFallar?.(encontrado);
        return null;
      } finally {
        setEnviando(false);
      }
    },
    [cliente, clave],
  );

  return { enviar, enviando, problema };
}
