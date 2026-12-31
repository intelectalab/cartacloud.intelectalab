import { deServidor } from '../sincronizacion/traductor';

const ESPERA_MS = 20_000;

export class SinNodo extends Error {}

export class FallaDelNodo extends Error {
  readonly codigo: string;
  readonly detalle: string;
  readonly datos: Record<string, unknown>;

  constructor(codigo: string, detalle: string, datos: Record<string, unknown>) {
    super(codigo);
    this.name = 'FallaDelNodo';
    this.codigo = codigo;
    this.detalle = detalle;
    this.datos = datos;
  }
}

export type BuscarEnElNodo = (direccion: string, opciones: RequestInit) => Promise<Response>;

export interface Pedido {
  usuarioId?: number;
  cuerpo?: unknown;
  senal?: AbortSignal | undefined;
  esperaMs?: number;
}

export async function claveDelEquipo(token: string): Promise<string> {
  const resumen = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(token));
  return [...new Uint8Array(resumen)].map((byte) => byte.toString(16).padStart(2, '0')).join('');
}

export function crearCliente(direccion: string, clave: string, buscar: BuscarEnElNodo) {
  return async (
    ruta: string,
    { usuarioId, cuerpo, senal, esperaMs = ESPERA_MS }: Pedido = {},
  ): Promise<Record<string, unknown>> => {
    let respuesta: Response;
    let contenido: unknown;
    try {
      const limite = AbortSignal.timeout(esperaMs);
      respuesta = await buscar(`${direccion}${ruta}`, {
        method: cuerpo === undefined ? 'GET' : 'POST',
        cache: 'no-store',
        signal: senal === undefined ? limite : AbortSignal.any([senal, limite]),
        headers: {
          Authorization: `Bearer ${clave}`,
          ...(usuarioId === undefined ? {} : { 'X-Usuario-Id': String(usuarioId) }),
          ...(cuerpo === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        ...(cuerpo === undefined ? {} : { body: JSON.stringify(cuerpo) }),
      });
      contenido = deServidor(await respuesta.json());
    } catch {
      throw new SinNodo();
    }
    const datos = (contenido ?? {}) as Record<string, unknown>;
    if (respuesta.ok) return datos;
    const { codigo, detalle } = datos as { codigo?: string; detalle?: string };
    throw new FallaDelNodo(codigo ?? 'desconocido', detalle ?? 'Vuelve a intentarlo.', datos);
  };
}

export type ClienteDelNodo = ReturnType<typeof crearCliente>;
