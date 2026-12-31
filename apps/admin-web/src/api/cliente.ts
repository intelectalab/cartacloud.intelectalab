import { leerProblema, respuestaInesperada, sinConexion } from './problema';

export type Parametros = Record<string, string | number | null | undefined>;

export interface Pagina<T> {
  datos: T[];
  siguienteCursor: string | null;
}

export interface Tramo {
  cursor: string | null;
  limite: number;
}

interface Ajustes {
  base: string;
  obtenerToken: () => string | null;
  alPerderSesion: (token: string) => void;
  buscar?: (direccion: string, opciones: RequestInit) => Promise<Response>;
}

interface Peticion {
  metodo: 'GET' | 'POST' | 'PATCH';
  cuerpo?: unknown;
  clave?: string;
  senal?: AbortSignal | undefined;
  archivo?: boolean;
}

export interface Cliente {
  leer: <T>(ruta: string, parametros?: Parametros, senal?: AbortSignal) => Promise<T>;
  listar: <T>(
    ruta: string,
    parametros: Parametros,
    tramo: Tramo,
    senal?: AbortSignal,
  ) => Promise<Pagina<T>>;
  crear: <T>(ruta: string, cuerpo: unknown, clave: string) => Promise<T>;
  modificar: <T>(ruta: string, cuerpo: unknown) => Promise<T>;
  descargar: (ruta: string, cuerpo: unknown) => Promise<Blob>;
}

function direccion(base: string, ruta: string, parametros: Parametros): string {
  const consulta = new URLSearchParams();
  for (const [nombre, valor] of Object.entries(parametros)) {
    if (valor !== undefined && valor !== null && valor !== '') consulta.set(nombre, String(valor));
  }
  const texto = consulta.toString();
  return `${base}${ruta}${texto === '' ? '' : `?${texto}`}`;
}

async function leerJson(respuesta: Response): Promise<unknown> {
  try {
    return await respuesta.json();
  } catch (motivo) {
    if (motivo instanceof DOMException && motivo.name === 'AbortError') throw motivo;
    return undefined;
  }
}

const RECHAZOS_AL_ENTRAR = ['credenciales_invalidas', 'falta_segundo_factor'];

function segundosDeEspera(respuesta: Response): number | undefined {
  const segundos = Number(respuesta.headers.get('Retry-After') ?? '');
  return Number.isSafeInteger(segundos) && segundos > 0 ? segundos : undefined;
}

const esCancelacion = (motivo: unknown): boolean =>
  motivo instanceof DOMException && motivo.name === 'AbortError';

export function crearCliente(ajustes: Ajustes): Cliente {
  const buscar = ajustes.buscar ?? ((destino, opciones) => fetch(destino, opciones));

  async function pedir(
    ruta: string,
    parametros: Parametros,
    { metodo, cuerpo, clave, senal, archivo = false }: Peticion,
  ): Promise<unknown> {
    const cabeceras = new Headers({ Accept: 'application/json' });
    const token = ajustes.obtenerToken();
    if (token !== null) cabeceras.set('Authorization', `Bearer ${token}`);
    if (clave !== undefined) cabeceras.set('Idempotency-Key', clave);
    if (cuerpo !== undefined) cabeceras.set('Content-Type', 'application/json');

    const respuesta = await buscar(direccion(ajustes.base, ruta, parametros), {
      method: metodo,
      headers: cabeceras,
      ...(cuerpo === undefined ? {} : { body: JSON.stringify(cuerpo) }),
      ...(senal === undefined ? {} : { signal: senal }),
    }).catch((motivo: unknown) => {
      throw esCancelacion(motivo) ? motivo : sinConexion();
    });

    if (respuesta.status === 202 || respuesta.status === 204) return undefined;
    if (respuesta.ok && archivo) return respuesta.blob();
    const contenido = await leerJson(respuesta);
    if (!respuesta.ok) {
      const problema = leerProblema(contenido, respuesta.status, segundosDeEspera(respuesta));
      const vencida = respuesta.status === 401 && !RECHAZOS_AL_ENTRAR.includes(problema.codigo);
      if (vencida && token !== null) ajustes.alPerderSesion(token);
      throw problema;
    }
    if (contenido === undefined) throw respuestaInesperada(respuesta.status);
    return contenido;
  }

  return {
    leer: (ruta, parametros = {}, senal) =>
      pedir(ruta, parametros, { metodo: 'GET', senal }) as Promise<never>,

    listar: async (ruta, parametros, tramo, senal) => {
      const contenido = (await pedir(
        ruta,
        { ...parametros, ...tramo },
        { metodo: 'GET', senal },
      )) as { datos?: unknown; siguiente_cursor?: unknown };
      const { datos, siguiente_cursor: siguiente } = contenido;
      if (!Array.isArray(datos)) throw respuestaInesperada(200);
      return {
        datos: datos as never[],
        siguienteCursor: typeof siguiente === 'string' ? siguiente : null,
      };
    },

    crear: (ruta, cuerpo, clave) =>
      pedir(ruta, {}, { metodo: 'POST', cuerpo, clave }) as Promise<never>,

    descargar: (ruta, cuerpo) =>
      pedir(ruta, {}, { metodo: 'POST', cuerpo, archivo: true }) as Promise<Blob>,

    modificar: (ruta, cuerpo) => pedir(ruta, {}, { metodo: 'PATCH', cuerpo }) as Promise<never>,
  };
}
