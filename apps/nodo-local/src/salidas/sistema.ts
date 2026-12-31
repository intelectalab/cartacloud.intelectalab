import { execFile } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import type { Impresora } from '../tipos.ts';
import { FalloDeImpresion, type EstadoDeImpresora, type Esperas } from './salida.ts';

const NO_EMPEZO = 2;
const SIN_CONEXION = 4;
const ESPERA_DE_CONSULTA_MS = 15_000;
const GUION = fileURLToPath(new URL('../../guiones/impresora-windows.ps1', import.meta.url));
const NOMBRE = /^[^\s-][^\r\n"]{0,199}$/;
const EN_WINDOWS = process.platform === 'win32';

interface Resultado {
  codigo: number;
  salida: string;
}
const ejecutar = (programa: string, argumentos: string[], esperaMs: number): Promise<Resultado> =>
  new Promise((listo) => {
    execFile(
      programa,
      argumentos,
      { timeout: esperaMs, windowsHide: true, encoding: 'utf8' },
      (error, salida) => {
        const codigo = error === null ? 0 : typeof error.code === 'number' ? error.code : -1;
        listo({ codigo, salida });
      },
    );
  });
const enPowerShell = (
  accion: string,
  impresora: string,
  archivo: string,
  esperaMs: number,
): Promise<Resultado> =>
  ejecutar(
    'powershell.exe',
    [
      '-NoProfile',
      '-NonInteractive',
      '-ExecutionPolicy',
      'Bypass',
      '-File',
      GUION,
      '-Accion',
      accion,
      '-Impresora',
      impresora,
      '-Archivo',
      archivo,
    ],
    esperaMs,
  );

export async function enviarAlSistema(
  { nombre_sistema }: Impresora,
  bytes: Buffer,
  alEmpezar: () => void,
  { impresionMs }: Esperas,
): Promise<void> {
  if (nombre_sistema === null || !NOMBRE.test(nombre_sistema))
    throw new FalloDeImpresion('impresora_sin_respuesta');
  const carpeta = mkdtempSync(join(tmpdir(), 'cartacloud-'));
  const archivo = join(carpeta, `${randomUUID()}.bin`);
  try {
    writeFileSync(archivo, bytes, { mode: 0o600 });
    alEmpezar();
    const espera = impresionMs + ESPERA_DE_CONSULTA_MS;
    const { codigo } = EN_WINDOWS
      ? await enPowerShell('imprimir', nombre_sistema, archivo, espera)
      : await ejecutar('lp', ['-d', nombre_sistema, '-o', 'raw', '--', archivo], espera);
    if (codigo === 0) return;
    const seguro = EN_WINDOWS ? codigo === NO_EMPEZO || codigo === SIN_CONEXION : codigo > 0;
    throw new FalloDeImpresion(seguro ? 'impresora_sin_respuesta' : 'impresion_incierta');
  } finally {
    rmSync(carpeta, { recursive: true, force: true });
  }
}

export async function estadoEnElSistema({ nombre_sistema }: Impresora): Promise<EstadoDeImpresora> {
  if (nombre_sistema === null || !NOMBRE.test(nombre_sistema)) return 'sin_respuesta';
  const { codigo, salida } = EN_WINDOWS
    ? await enPowerShell('estado', nombre_sistema, '', ESPERA_DE_CONSULTA_MS)
    : await ejecutar('lpstat', ['-p', nombre_sistema], ESPERA_DE_CONSULTA_MS);
  return codigo === 0 && !salida.includes('disabled') ? 'lista' : 'sin_respuesta';
}

export async function impresorasInstaladas(): Promise<string[]> {
  const { codigo, salida } = EN_WINDOWS
    ? await enPowerShell('listar', '', '', ESPERA_DE_CONSULTA_MS)
    : await ejecutar('lpstat', ['-e'], ESPERA_DE_CONSULTA_MS);
  return codigo === 0
    ? salida
        .split(/\r?\n/)
        .map((nombre) => nombre.trim())
        .filter((nombre) => NOMBRE.test(nombre))
        .slice(0, 50)
    : [];
}
