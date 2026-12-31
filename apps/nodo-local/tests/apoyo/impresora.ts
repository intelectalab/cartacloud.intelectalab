import { createServer, type Server, type Socket } from 'node:net';
import type { AddressInfo } from 'node:net';

export type Conducta = 'normal' | 'muda' | 'sin_papel' | 'abierta' | 'corta_a_mitad';

const PREGUNTA_FUERA_DE_LINEA = '\x10\x04\x02';
const PREGUNTA_DE_PAPEL = '\x10\x04\x04';
const CONFIRMACION = '\x1dr\x01';

export class ImpresoraDePrueba {
  trabajos: string[] = [];
  conducta: Conducta = 'normal';
  demoraMs = 0;
  puerto = 0;
  #servidor: Server | null = null;
  #conexiones = new Set<Socket>();

  async encender(puerto = this.puerto): Promise<number> {
    const servidor = createServer((conexion) => {
      this.#atender(conexion);
    });
    this.#servidor = servidor;
    await new Promise<void>((listo) => servidor.listen(puerto, '127.0.0.1', listo));
    this.puerto = (servidor.address() as AddressInfo).port;
    return this.puerto;
  }

  async apagar(): Promise<void> {
    const servidor = this.#servidor;
    this.#servidor = null;
    for (const conexion of this.#conexiones) conexion.destroy();
    if (servidor) await new Promise((listo) => servidor.close(listo));
  }

  get papel(): string {
    return this.trabajos.join('\n');
  }

  #atender(conexion: Socket): void {
    this.#conexiones.add(conexion);
    let recibido = '';
    const guardar = () => {
      if (recibido !== '') this.trabajos.push(recibido);
      recibido = '';
    };
    const responder = (byte: number) => {
      if (this.conducta !== 'muda') conexion.write(Buffer.from([byte]));
    };
    conexion.on('error', () => undefined);
    conexion.on('close', () => {
      this.#conexiones.delete(conexion);
      guardar();
    });
    conexion.on('end', guardar);
    conexion.on('data', (bytes) => {
      let texto = bytes.toString('latin1');
      if (texto.includes(PREGUNTA_FUERA_DE_LINEA)) {
        texto = texto.replace(PREGUNTA_FUERA_DE_LINEA, '');
        responder(this.conducta === 'abierta' ? 0x16 : 0x12);
      }
      if (texto.includes(PREGUNTA_DE_PAPEL)) {
        texto = texto.replace(PREGUNTA_DE_PAPEL, '');
        responder(this.conducta === 'sin_papel' ? 0x72 : 0x12);
      }
      const confirma = texto.includes(CONFIRMACION);
      recibido += texto.replace(CONFIRMACION, '');
      if (recibido !== '' && this.conducta === 'corta_a_mitad') {
        conexion.resetAndDestroy();
        return;
      }
      if (confirma) {
        setTimeout(() => {
          guardar();
          responder(0);
        }, this.demoraMs);
      }
    });
  }
}
