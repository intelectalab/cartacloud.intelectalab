import { useEffect, useState, useSyncExternalStore } from 'react';

const CLAVE_DEL_TEMA = 'pos-tema';
export type Tema = 'claro' | 'oscuro';

export function useTema(): [Tema, () => void] {
  const [tema, setTema] = useState<Tema>(() =>
    localStorage.getItem(CLAVE_DEL_TEMA) === 'oscuro' ? 'oscuro' : 'claro',
  );
  useEffect(() => {
    document.documentElement.dataset['tema'] = tema;
    localStorage.setItem(CLAVE_DEL_TEMA, tema);
  }, [tema]);
  return [
    tema,
    () => {
      setTema(tema === 'claro' ? 'oscuro' : 'claro');
    },
  ];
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
