import { timingSafeEqual } from 'node:crypto';
import { createServer, type IncomingMessage, type Server, type ServerResponse } from 'node:http';
import { BlockList, isIP, type AddressInfo } from 'node:net';
import type { Almacen } from './almacen.ts';
import type { Cuentas } from './cuentas.ts';
import { ErrorDelNodo, invalido } from './errores.ts';
import type { Nube } from './nube.ts';
import { Trabajos } from './trabajos.ts';
import type { Dispositivo, Objeto, Quien, Usuario } from './tipos.ts';

const MAXIMO_DE_CUERPO = 1_048_576;
const ESPERA_MAXIMA_S = 25;
const SEGUNDO_MS = 1000;
const ORIGENES_DE_LA_APP = ['http://localhost', 'https://localhost', 'capacitor://localhost'];
const PRIVADAS = new BlockList();
for (const [red, bits] of [
  ['10.0.0.0', 8],
  ['172.16.0.0', 12],
  ['192.168.0.0', 16],
  ['169.254.0.0', 16],
  ['127.0.0.0', 8],
] as const) {
  PRIVADAS.addSubnet(red, bits, 'ipv4');
}
PRIVADAS.addSubnet('fc00::', 7, 'ipv6');
PRIVADAS.addSubnet('fe80::', 10, 'ipv6');
PRIVADAS.addAddress('::1', 'ipv6');

export const esPrivada = (direccion: string): boolean => {
  const limpia = direccion.replace(/^::ffff:(?=\d+\.)/i, '').replace(/%.*$/, '');
  const familia = isIP(limpia);
  return familia !== 0 && PRIVADAS.check(limpia, familia === 4 ? 'ipv4' : 'ipv6');
};

interface Partes {
  almacen: Almacen;
  cuentas: Cuentas;
  trabajos: Trabajos;
  nube: Nube;
  version: string;
}
interface Peticion {
  ruta: string;
  consulta: URLSearchParams;
  original: IncomingMessage;
  respuesta: ServerResponse;
}

async function leerCuerpo(peticion: IncomingMessage): Promise<unknown> {
  const partes: Buffer[] = [];
  let largo = 0;
  for await (const parte of peticion as AsyncIterable<Buffer>) {
    largo += parte.length;
    if (largo > MAXIMO_DE_CUERPO) throw invalido('cuerpo');
    partes.push(parte);
  }
  try {
    return largo === 0 ? {} : (JSON.parse(Buffer.concat(partes).toString('utf8')) as unknown);
  } catch {
    throw invalido('cuerpo');
  }
}

export class Servidor {
  #partes: Partes;
  #servidor: Server;
  #detenido = false;

  constructor(partes: Partes) {
    this.#partes = partes;
    this.#servidor = createServer((peticion, respuesta) => {
      void this.#atender(peticion, respuesta);
    });
  }

  escuchar(puerto: number, direccion: string): Promise<number> {
    return new Promise((listo, fallo) => {
      this.#servidor.once('error', fallo);
      this.#servidor.listen(puerto, direccion, () => {
        this.#servidor.off('error', fallo);
        listo((this.#servidor.address() as AddressInfo).port);
      });
    });
  }

  async detener(): Promise<void> {
    this.#detenido = true;
    this.#partes.almacen.novedades.emit('aviso');
    if (!this.#servidor.listening) return;
    const cierre = new Promise((listo) => this.#servidor.close(listo));
    this.#servidor.closeAllConnections();
    await cierre;
  }

  async #atender(original: IncomingMessage, respuesta: ServerResponse): Promise<void> {
    let estado = 200;
    let cuerpo: Objeto | null;
    try {
      this.#revisarProcedencia(original, respuesta);
      const url = new URL(original.url ?? '/', 'http://nodo');
      cuerpo =
        original.method === 'OPTIONS'
          ? null
          : await this.#responder({
              ruta: url.pathname,
              consulta: url.searchParams,
              original,
              respuesta,
            });
      if (cuerpo === null) estado = 204;
    } catch (motivo) {
      const error = motivo instanceof ErrorDelNodo ? motivo : new ErrorDelNodo('error_interno');
      if (!(motivo instanceof ErrorDelNodo)) console.error(new Date().toISOString(), motivo);
      estado = error.estado;
      cuerpo = error.problema();
    }
    if (respuesta.destroyed) return;
    respuesta.setHeader('Cache-Control', 'no-store');
    if (cuerpo === null) {
      respuesta.writeHead(estado).end();
      return;
    }
    respuesta
      .writeHead(estado, {
        'Content-Type': estado < 400 ? 'application/json' : 'application/problem+json',
      })
      .end(JSON.stringify(cuerpo));
  }

  #origenes(): string[] {
    try {
      return [...ORIGENES_DE_LA_APP, ...this.#partes.almacen.configuracion().origenes];
    } catch {
      return ORIGENES_DE_LA_APP;
    }
  }

  #revisarProcedencia({ headers, socket }: IncomingMessage, respuesta: ServerResponse): void {
    const servidor = (headers.host ?? '').replace(/:\d+$/, '').replace(/^\[|\]$/g, '');
    const { origin } = headers;
    const permitido = origin === undefined || this.#origenes().includes(origin);
    if (
      !esPrivada(socket.remoteAddress ?? '') ||
      (servidor !== 'localhost' && isIP(servidor) === 0) ||
      !permitido
    )
      throw new ErrorDelNodo('origen_no_permitido');
    if (origin === undefined) return;
    respuesta.setHeader('Access-Control-Allow-Origin', origin);
    respuesta.setHeader('Vary', 'Origin');
    respuesta.setHeader('Access-Control-Allow-Methods', 'GET, POST');
    respuesta.setHeader(
      'Access-Control-Allow-Headers',
      'Authorization, Content-Type, X-Usuario-Id',
    );
    respuesta.setHeader('Access-Control-Allow-Private-Network', 'true');
    respuesta.setHeader('Access-Control-Max-Age', '600');
  }

  #dispositivo({ headers }: IncomingMessage): Dispositivo {
    const { dispositivos } = this.#partes.almacen.configuracion();
    const clave = /^Bearer ([0-9a-f]{64})$/.exec(headers.authorization ?? '')?.[1];
    const recibida = Buffer.from(clave ?? '', 'hex');
    const dueno = dispositivos.find((uno) => {
      const suya = Buffer.from(uno.clave, 'hex');
      return suya.length === recibida.length && suya.length > 0 && timingSafeEqual(suya, recibida);
    });
    if (!dueno) throw new ErrorDelNodo('no_autorizado');
    return dueno;
  }

  #quien(original: IncomingMessage): Quien {
    const dispositivo = this.#dispositivo(original);
    const id = Number(original.headers['x-usuario-id']);
    const usuario: Usuario | undefined = this.#partes.almacen
      .configuracion()
      .usuarios.find((uno) => uno.id === id);
    if (!usuario) throw new ErrorDelNodo('persona_no_valida');
    return { dispositivo, usuario };
  }

  async #responder(peticion: Peticion): Promise<Objeto> {
    const { ruta, original, consulta } = peticion;
    const { almacen, cuentas, trabajos } = this.#partes;
    if (original.method === 'GET') {
      if (ruta === '/salud') return this.#salud();
      this.#dispositivo(original);
      switch (ruta) {
        case '/cuentas':
          return { ultimo_aviso: almacen.ultimoAviso(), cuentas: almacen.cuentas() };
        case '/comandas':
          return {
            ultimo_aviso: almacen.ultimoAviso(),
            comandas: cuentas.enCocina(
              consulta.has('area_id') ? Number(consulta.get('area_id')) : null,
            ),
          };
        case '/trabajos':
          return { trabajos: almacen.trabajosPor('error', 'incierto') };
        case '/avisos':
          return this.#esperarAvisos(peticion);
      }
    }
    if (original.method === 'POST') {
      const quien = this.#quien(original);
      const cuerpo = await leerCuerpo(original);
      if (ruta === '/cuentas/operaciones') return { ...(await cuentas.operar(cuerpo, quien)) };
      if (ruta === '/imprimir')
        return { ...(await this.#impreso(trabajos.recibir(cuerpo, quien.usuario))) };
      const [, coleccion, id = '', accion] = ruta.split('/');
      if (coleccion === 'trabajos' && accion === 'reintento')
        return this.#impreso(trabajos.reintentar(id.toLowerCase(), cuerpo));
      if (coleccion === 'comandas' && accion === 'estado')
        return { comanda: cuentas.avanzarComanda(id.toLowerCase(), cuerpo) };
    }
    throw new ErrorDelNodo('no_encontrado');
  }

  async #impreso(trabajo: Promise<Objeto | object>): Promise<Objeto> {
    return { trabajo: await trabajo };
  }

  #salud(): Objeto {
    const { almacen, nube, trabajos, version } = this.#partes;
    const comunes = {
      version,
      nodo_id: nube.enlace()?.nodo_id ?? null,
      hora: new Date().toISOString(),
      nube: nube.conectada ? 'conectado' : 'sin_conexion',
      ultimo_contacto: almacen.leer('ultimo_contacto'),
      comandas_por_subir: almacen.comandasPorSubir(),
    };
    try {
      const { local, impresoras } = almacen.configuracion();
      return {
        ...comunes,
        estado: 'activo',
        local_id: local.id,
        impresoras: impresoras.map(({ id, nombre }) => ({
          id,
          nombre,
          estado: trabajos.estados.get(id) ?? 'sin_comprobar',
        })),
      };
    } catch (motivo) {
      const revocado = motivo instanceof ErrorDelNodo && motivo.codigo === 'nodo_revocado';
      return {
        ...comunes,
        estado: revocado ? 'revocado' : 'sin_registrar',
        local_id: null,
        impresoras: [],
      };
    }
  }

  async #esperarAvisos({ consulta, original, respuesta }: Peticion): Promise<Objeto> {
    const { almacen } = this.#partes;
    const desde = Number(consulta.get('desde') ?? Number.NaN);
    const espera = Number(consulta.get('espera') ?? ESPERA_MAXIMA_S);
    if (!Number.isSafeInteger(desde) || desde < 0) throw invalido('desde');
    if (!Number.isFinite(espera) || espera < 0 || espera > ESPERA_MAXIMA_S)
      throw invalido('espera');
    const limite = Date.now() + espera * SEGUNDO_MS;
    for (;;) {
      this.#dispositivo(original);
      const novedades = almacen.avisosDesde(desde);
      const falta = limite - Date.now();
      if (novedades.recargar || novedades.avisos.length > 0 || falta <= 0 || this.#detenido)
        return { ...novedades };
      await new Promise<void>((listo) => {
        const seguir = () => {
          clearTimeout(reloj);
          almacen.novedades.off('aviso', seguir);
          respuesta.off('close', seguir);
          listo();
        };
        const reloj = setTimeout(seguir, falta);
        almacen.novedades.on('aviso', seguir);
        respuesta.on('close', seguir);
      });
      if (respuesta.destroyed) return {};
    }
  }
}
