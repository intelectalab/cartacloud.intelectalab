const CLAVE = 'cartacloud.sesion';

export interface AlmacenDeToken {
  leer: () => string | null;
  guardar: (token: string) => void;
  olvidar: (token?: string) => void;
  alCambiar: (avisar: () => void) => () => void;
}

export function crearAlmacenDeToken(almacen: Storage): AlmacenDeToken {
  const interesados = new Set<() => void>();
  const avisar = () => {
    for (const interesado of interesados) interesado();
  };
  const leer = () => almacen.getItem(CLAVE);
  return {
    leer,
    guardar: (token) => {
      almacen.setItem(CLAVE, token);
      avisar();
    },
    olvidar: (token) => {
      if (token !== undefined && token !== leer()) return;
      almacen.removeItem(CLAVE);
      avisar();
    },
    alCambiar: (interesado) => {
      interesados.add(interesado);
      return () => {
        interesados.delete(interesado);
      };
    },
  };
}
