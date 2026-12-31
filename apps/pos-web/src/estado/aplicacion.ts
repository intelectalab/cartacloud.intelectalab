import { marcaDesde } from '@panel/marca/desde';
import { MARCA_DE_FABRICA } from '@panel/marca/marca';
import { variablesDeMarca } from '@panel/marca/variables';
import { useEffect, useMemo, useSyncExternalStore } from 'react';
import { useFoto } from './contexto';

const CLAVE_DEL_TEMA = 'pos-tema';
export type Tema = 'claro' | 'oscuro';

const oyentesDelTema = new Set<() => void>();
const escucharTema = (oyente: () => void) => {
  oyentesDelTema.add(oyente);
  return () => oyentesDelTema.delete(oyente);
};
const leerTema = (): Tema =>
  localStorage.getItem(CLAVE_DEL_TEMA) === 'oscuro' ? 'oscuro' : 'claro';

export function useTema(): [Tema, () => void] {
  const tema = useSyncExternalStore(escucharTema, leerTema);
  useEffect(() => {
    document.documentElement.dataset['tema'] = tema;
  }, [tema]);
  return [
    tema,
    () => {
      localStorage.setItem(CLAVE_DEL_TEMA, tema === 'claro' ? 'oscuro' : 'claro');
      for (const oyente of oyentesDelTema) oyente();
    },
  ];
}

export function useMarca() {
  const { personalizacion } = useFoto().carta;
  return useMemo(() => {
    const valores = (cual: string) =>
      personalizacion.find(({ seccion }) => seccion === cual)?.valores ?? {};
    const textos = Object.entries({ ...valores('marca'), ...valores('colores') }).filter(
      (par): par is [string, string] => typeof par[1] === 'string',
    );
    return marcaDesde(Object.fromEntries(textos), MARCA_DE_FABRICA);
  }, [personalizacion]);
}

export function useVestirDeMarca(): void {
  const marca = useMarca();
  const tema = useSyncExternalStore(escucharTema, leerTema);
  useEffect(() => {
    const { style } = document.documentElement;
    const variables = Object.entries(variablesDeMarca(marca, tema));
    for (const [nombre, valor] of variables) style.setProperty(nombre, valor);
    document.title = marca.nombre;
    return () => {
      for (const [nombre] of variables) style.removeProperty(nombre);
    };
  }, [marca, tema]);
}

interface PedidoDeInstalacion extends Event {
  prompt: () => Promise<unknown>;
}

let instalacion: PedidoDeInstalacion | null = null;
let version: ServiceWorker | null = null;
let arranque: 'listo' | 'preparando' | 'imposible' = 'preparando';
const oyentes = new Set<() => void>();
const avisar = () => {
  for (const oyente of oyentes) oyente();
};
const escuchar = (oyente: () => void) => {
  oyentes.add(oyente);
  return () => oyentes.delete(oyente);
};

export const useInstalacion = () => useSyncExternalStore(escuchar, () => instalacion);
export const useVersionNueva = () => useSyncExternalStore(escuchar, () => version);

export const useArranqueSinRed = () => useSyncExternalStore(escuchar, () => arranque);

export async function instalar(): Promise<void> {
  await instalacion?.prompt();
  instalacion = null;
  avisar();
}

export function actualizar(): void {
  version?.postMessage('actualizar');
}

export function prepararSinRed(): void {
  window.addEventListener('beforeinstallprompt', (evento) => {
    evento.preventDefault();
    instalacion = evento as PedidoDeInstalacion;
    avisar();
  });
  const anotar = (nuevo: typeof arranque) => {
    arranque = nuevo;
    avisar();
  };
  if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
    anotar('imposible');
    return;
  }
  void navigator.serviceWorker.ready.then(() => {
    anotar('listo');
  });
  const habiaVersion = navigator.serviceWorker.controller !== null;
  navigator.serviceWorker.addEventListener('controllerchange', () => {
    if (habiaVersion) location.reload();
  });
  const alRegistrar = (registro: ServiceWorkerRegistration) => {
    const revisar = () => {
      if (registro.waiting && navigator.serviceWorker.controller) {
        version = registro.waiting;
        avisar();
      }
    };
    revisar();
    registro.addEventListener('updatefound', () => {
      registro.installing?.addEventListener('statechange', revisar);
    });
  };
  navigator.serviceWorker.register('/trabajador.js').then(alRegistrar, () => {
    if (!habiaVersion) anotar('imposible');
  });
}
