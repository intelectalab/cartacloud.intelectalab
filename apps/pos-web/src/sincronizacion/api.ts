import type { Equipo, Operacion } from '../datos/tipos';
import {
  deServidor,
  leerCarga,
  leerDescarga,
  leerRegistro,
  operacionParaEnviar,
  type Descarga,
  type RespuestaDeCarga,
} from './traductor';

export const VERSION_DE_LA_APLICACION = '0.1.0';
const ESPERA_MAXIMA_MS = 20_000;

export type TipoDeFalla = 'sin_red' | 'sin_acceso' | 'revocado' | 'falla';

export class FallaDelServidor extends Error {
  readonly tipo: TipoDeFalla;
  readonly titulo: string;
  readonly detalle: string;

  constructor(tipo: TipoDeFalla, titulo: string, detalle: string) {
    super(tipo);
    this.name = 'FallaDelServidor';
    this.tipo = tipo;
    this.titulo = titulo;
    this.detalle = detalle;
  }
}

export interface Servidor {
  registrar: (codigo: string, nombre: string) => Promise<{ equipo: Equipo; horaServidor: number }>;
  subir: (
    token: string,
    operaciones: readonly Operacion[],
    horaDispositivo: string,
    enCola: number,
  ) => Promise<RespuestaDeCarga>;
  descargar: (token: string, desde: string | undefined) => Promise<Descarga>;
  comprobarCupon: (
    equipo: Equipo,
    usuarioId: number,
    codigo: string,
  ) => Promise<{ disponible: boolean; mensaje: string | null }>;
  consultarTarjeta: (
    equipo: Equipo,
    usuarioId: number,
    codigo: string,
  ) => Promise<{ saldoCent: number; venceEn: string | null; estado: string }>;
  venderTarjeta: (
    equipo: Equipo,
    usuarioId: number,
    venta: { montoCent: number; clave: string },
  ) => Promise<TarjetaVendida>;
}

export interface TarjetaVendida {
  codigo: string;
  saldoCent: number;
  venceEn: string | null;
}

type Buscar = (direccion: string, opciones: RequestInit) => Promise<Response>;

const sinRed = () =>
  new FallaDelServidor(
    'sin_red',
    'No hay conexión con CartaCloud',
    'Revisa el internet de este equipo e inténtalo de nuevo.',
  );

const tipoSegun = (estado: number): TipoDeFalla => {
  if (estado === 401) return 'sin_acceso';
  return estado === 403 ? 'revocado' : 'falla';
};

const texto = (valor: unknown, siFalta: string): string =>
  typeof valor === 'string' && valor !== '' ? valor : siFalta;

export function crearServidor(
  buscar: Buscar = (direccion, opciones) => fetch(direccion, opciones),
): Servidor {
  const conPersona = async <T>(
    { token, localId }: Equipo,
    usuarioId: number,
    ruta: string,
    datos: Record<string, unknown>,
    clave: string = crypto.randomUUID(),
  ): Promise<T> =>
    deServidor(
      await pedir(
        ruta,
        token,
        { local_id: localId, ...datos },
        { 'Idempotency-Key': clave, 'X-Usuario-Id': String(usuarioId) },
      ),
    ) as T;

  async function pedir(
    ruta: string,
    token: string | null,
    cuerpo?: unknown,
    cabeceras: Record<string, string> = {},
  ): Promise<unknown> {
    let respuesta: Response;
    let contenido: unknown;
    try {
      respuesta = await buscar(ruta, {
        method: cuerpo === undefined ? 'GET' : 'POST',
        cache: 'no-store',
        signal: AbortSignal.timeout(ESPERA_MAXIMA_MS),
        headers: {
          Accept: 'application/json',
          ...(token === null ? {} : { Authorization: `Bearer ${token}` }),
          ...(cuerpo === undefined ? {} : { 'Content-Type': 'application/json' }),
          ...cabeceras,
        },
        ...(cuerpo === undefined ? {} : { body: JSON.stringify(cuerpo) }),
      });
      contenido = await respuesta.json().catch(() => null);
    } catch {
      throw sinRed();
    }
    if (respuesta.ok && contenido !== null) return contenido;
    const { title, detalle } = (contenido ?? {}) as { title?: unknown; detalle?: unknown };
    throw new FallaDelServidor(
      tipoSegun(respuesta.status),
      texto(title, 'Algo no salió bien'),
      texto(detalle, 'Inténtalo de nuevo en unos minutos. Si sigue igual, avisa a soporte.'),
    );
  }

  return {
    comprobarCupon: (equipo, usuarioId, codigo) =>
      conPersona(equipo, usuarioId, '/v1/cupones/comprobacion', { codigo }),
    consultarTarjeta: (equipo, usuarioId, codigo) =>
      conPersona(equipo, usuarioId, '/v1/tarjetas-regalo/consulta', { codigo }),
    venderTarjeta: (equipo, usuarioId, { montoCent, clave }) =>
      conPersona(equipo, usuarioId, '/v1/tarjetas-regalo/venta', { monto_cent: montoCent }, clave),
    registrar: async (codigo, nombre) =>
      leerRegistro(
        await pedir('/v1/dispositivos/registro', null, {
          codigo_enlace: codigo,
          nombre,
          version_app: VERSION_DE_LA_APLICACION,
        }),
        nombre,
      ),
    subir: async (token, operaciones, horaDispositivo, enCola) =>
      leerCarga(
        await pedir('/v1/sync/carga', token, {
          hora_dispositivo: horaDispositivo,
          version_app: VERSION_DE_LA_APLICACION,
          en_cola: enCola,
          operaciones: operaciones.map(operacionParaEnviar),
        }),
      ),
    descargar: async (token, desde) =>
      leerDescarga(
        await pedir(
          `/v1/sync/descarga${desde === undefined ? '' : `?desde=${encodeURIComponent(desde)}`}`,
          token,
        ),
      ),
  };
}
