import { crearCliente } from '@panel/api/cliente';
import { ProblemaDeApi, respuestaInesperada } from '@panel/api/problema';
import { useCallback, useEffect, useRef, useState } from 'react';

const api = crearCliente({
  base: '/v1/publico',
  obtenerToken: () => null,
  alPerderSesion: () => undefined,
});

const comoProblema = (motivo: unknown): ProblemaDeApi =>
  motivo instanceof ProblemaDeApi ? motivo : respuestaInesperada(0);

interface Lectura<T> {
  ruta: string | null;
  datos?: T;
  problema?: ProblemaDeApi;
}

export function useLectura<T>(ruta: string | null, cadaMs = 0) {
  const [lectura, setLectura] = useState<Lectura<T>>({ ruta });
  const [vuelta, setVuelta] = useState(0);
  useEffect(() => {
    if (ruta === null) return;
    const corte = new AbortController();
    let espera: ReturnType<typeof setTimeout> | undefined;
    const programar = () => {
      if (cadaMs > 0 && !corte.signal.aborted) espera = setTimeout(repetir, cadaMs);
    };
    const repetir = () => {
      if (document.hidden) document.addEventListener('visibilitychange', traer, { once: true });
      else traer();
    };
    const traer = () => {
      api
        .leer<T>(ruta, {}, corte.signal)
        .then(
          (datos) => {
            setLectura({ ruta, datos });
          },
          (motivo: unknown) => {
            if (corte.signal.aborted) return;
            const problema = comoProblema(motivo);
            setLectura((antes) => {
              const conservar = antes.ruta === ruta && problema.estado !== 404;
              return {
                ruta,
                problema,
                ...(conservar && antes.datos ? { datos: antes.datos } : {}),
              };
            });
          },
        )
        .finally(programar);
    };
    traer();
    return () => {
      corte.abort();
      clearTimeout(espera);
      document.removeEventListener('visibilitychange', traer);
    };
  }, [ruta, cadaMs, vuelta]);
  const actual: Lectura<T> = lectura.ruta === ruta ? lectura : { ruta };
  const volver = useCallback(() => {
    setVuelta((antes) => antes + 1);
  }, []);
  return { datos: actual.datos, problema: actual.problema, volver };
}

export interface Creado {
  seguimiento: string;
  codigo?: string;
}

export function useEnvio(alTerminar: (respuesta: Creado) => void) {
  const intento = useRef({ huella: '', clave: '' });
  const [enviando, setEnviando] = useState(false);
  const [problema, setProblema] = useState<ProblemaDeApi | null>(null);
  const enviar = (ruta: string, cuerpo?: unknown) => {
    if (enviando) return;
    const huella = JSON.stringify([ruta, cuerpo]);
    if (intento.current.huella !== huella) {
      intento.current = { huella, clave: crypto.randomUUID() };
    }
    setEnviando(true);
    setProblema(null);
    api
      .crear<Creado>(ruta, cuerpo, intento.current.clave)
      .then(
        (respuesta) => {
          intento.current = { huella: '', clave: '' };
          alTerminar(respuesta);
        },
        (motivo: unknown) => {
          setProblema(comoProblema(motivo));
        },
      )
      .finally(() => {
        setEnviando(false);
      });
  };
  return {
    enviar,
    enviando,
    problema,
    olvidar: () => {
      setProblema(null);
    },
  };
}
