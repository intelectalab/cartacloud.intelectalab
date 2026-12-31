import { connect, type Socket } from 'node:net';
import type { Impresora } from '../tipos.ts';
import { FalloDeImpresion, type EstadoDeImpresora, type Esperas } from './salida.ts';

const FUERA_DE_LINEA = Buffer.from([0x10, 0x04, 0x02]);
const PAPEL = Buffer.from([0x10, 0x04, 0x04]);
const CONFIRMAR = Buffer.from([0x1d, 0x72, 0x01]);
const TAPA_ABIERTA = 0x04;
const FIN_DE_PAPEL = 0x60;
const PAUSA_AL_CERRAR_MS = 300;

class Conexion {
  cortada = false;
  #socket: Socket;
  #recibidos: number[] = [];
  #alCambiar: () => void = () => undefined;

  constructor(socket: Socket) {
    this.#socket = socket;
    socket.on('data', (bytes) => {
      this.#recibidos.push(...bytes);
      this.#alCambiar();
    });
    const cortar = () => {
      this.cortada = true;
      this.#alCambiar();
    };
    socket.on('error', cortar);
    socket.on('close', cortar);
  }

  static abrir({ ip, puerto }: Impresora, esperaMs: number): Promise<Conexion> {
    return new Promise((listo, fallo) => {
      const socket = connect({ host: ip ?? '', port: puerto });
      const rendirse = () => {
        socket.destroy();
        fallo(new FalloDeImpresion('impresora_sin_respuesta'));
      };
      const reloj = setTimeout(rendirse, esperaMs);
      socket.once('error', () => {
        clearTimeout(reloj);
        rendirse();
      });
      socket.once('connect', () => {
        clearTimeout(reloj);
        listo(new Conexion(socket));
      });
    });
  }

  enviar(bytes: Buffer): void {
    if (!this.cortada) this.#socket.write(bytes);
  }

  async preguntar(pregunta: Buffer, esperaMs: number): Promise<number | null> {
    this.#recibidos = [];
    this.enviar(pregunta);
    await this.#esperar(() => this.#recibidos.length > 0 || this.cortada, esperaMs);
    return this.#recibidos[0] ?? null;
  }

  async terminar(esperaMs: number): Promise<void> {
    const entrega = { hecha: false };
    this.#socket.end(() => {
      entrega.hecha = true;
      this.#alCambiar();
    });
    await this.#esperar(() => entrega.hecha || this.cortada, esperaMs);
    if (!entrega.hecha) throw new FalloDeImpresion('impresion_incierta');
    await this.#esperar(() => this.cortada, PAUSA_AL_CERRAR_MS);
    this.cerrar();
  }

  cerrar(): void {
    this.#socket.destroy();
  }

  #esperar(cumple: () => boolean, esperaMs: number): Promise<void> {
    return new Promise((listo) => {
      const acabar = () => {
        clearTimeout(reloj);
        this.#alCambiar = () => undefined;
        listo();
      };
      const reloj = setTimeout(acabar, esperaMs);
      this.#alCambiar = () => {
        if (cumple()) acabar();
      };
      this.#alCambiar();
    });
  }
}

async function revisar(
  conexion: Conexion,
  { estadoMs }: Esperas,
): Promise<EstadoDeImpresora | 'no_informa'> {
  const linea = await conexion.preguntar(FUERA_DE_LINEA, estadoMs);
  if (conexion.cortada) return 'sin_respuesta';
  if (linea === null) return 'no_informa';
  if ((linea & TAPA_ABIERTA) !== 0) return 'abierta';
  const papel = await conexion.preguntar(PAPEL, estadoMs);
  return papel !== null && (papel & FIN_DE_PAPEL) !== 0 ? 'sin_papel' : 'lista';
}

export async function enviarPorRed(
  impresora: Impresora,
  bytes: Buffer,
  alEmpezar: () => void,
  esperas: Esperas,
): Promise<void> {
  const conexion = await Conexion.abrir(impresora, esperas.conexionMs);
  try {
    const estado = await revisar(conexion, esperas);
    if (estado === 'sin_respuesta') throw new FalloDeImpresion('impresora_sin_respuesta');
    if (estado === 'sin_papel' || estado === 'abierta')
      throw new FalloDeImpresion(`impresora_${estado}`);
    alEmpezar();
    conexion.enviar(bytes);
    if (estado === 'lista') {
      const confirmado = await conexion.preguntar(CONFIRMAR, esperas.impresionMs);
      if (
        confirmado === null &&
        (conexion.cortada || (await revisar(conexion, esperas)) !== 'lista')
      )
        throw new FalloDeImpresion('impresion_incierta');
      return;
    }
    await conexion.terminar(esperas.impresionMs);
  } finally {
    conexion.cerrar();
  }
}

export async function estadoPorRed(
  impresora: Impresora,
  esperas: Esperas,
): Promise<EstadoDeImpresora> {
  try {
    const conexion = await Conexion.abrir(impresora, esperas.conexionMs);
    try {
      const estado = await revisar(conexion, esperas);
      return estado === 'no_informa' ? 'lista' : estado;
    } finally {
      conexion.cerrar();
    }
  } catch {
    return 'sin_respuesta';
  }
}
