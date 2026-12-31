import { readFileSync } from 'node:fs';
import { Almacen } from './almacen.ts';
import { Cuentas } from './cuentas.ts';
import { Nube } from './nube.ts';
import { ESPERAS, type Esperas } from './salidas/salida.ts';
import { Servidor } from './servidor.ts';
import { Trabajos } from './trabajos.ts';

const { version } = JSON.parse(
  readFileSync(new URL('../package.json', import.meta.url), 'utf8'),
) as { version: string };
const CONTACTO_MS = 15_000;
const REVISION_MS = 60_000;
const LIMPIEZA_MS = 3_600_000;

export interface Nodo {
  almacen: Almacen;
  cuentas: Cuentas;
  trabajos: Trabajos;
  nube: Nube;
  escuchar: (puerto: number, direccion: string) => Promise<number>;
  acompanar: () => void;
  detener: () => Promise<void>;
}

export function crearNodo({
  carpeta,
  esperas = ESPERAS,
}: {
  carpeta: string;
  esperas?: Esperas;
}): Nodo {
  const almacen = new Almacen(carpeta);
  const trabajos = new Trabajos(almacen, esperas);
  const cuentas = new Cuentas(almacen, trabajos);
  const nube = new Nube(almacen, trabajos, version);
  const servidor = new Servidor({ almacen, cuentas, trabajos, nube, version });
  const relojes: NodeJS.Timeout[] = [];
  let detenido = false;
  const repetir = (accion: () => Promise<void> | void, cadaMs: number): void => {
    const intentar = async () => {
      if (detenido) return;
      try {
        await accion();
      } catch (motivo) {
        console.error(new Date().toISOString(), motivo);
      }
    };
    void intentar();
    relojes.push(setInterval(() => void intentar(), cadaMs));
  };
  trabajos.recuperar();
  return {
    almacen,
    cuentas,
    trabajos,
    nube,
    escuchar: (puerto, direccion) => servidor.escuchar(puerto, direccion),
    acompanar: () => {
      repetir(() => nube.sincronizar(), CONTACTO_MS);
      repetir(
        () =>
          nube.enlace() === null ||
          almacen.leer('configuracion') === null ||
          almacen.leer('revocado') === true
            ? undefined
            : trabajos.comprobarImpresoras(),
        REVISION_MS,
      );
      repetir(() => {
        almacen.limpiar();
      }, LIMPIEZA_MS);
    },
    detener: async () => {
      if (detenido) return;
      detenido = true;
      relojes.forEach(clearInterval);
      trabajos.detener();
      await servidor.detener();
      await nube.terminar();
      almacen.cerrar();
    },
  };
}
