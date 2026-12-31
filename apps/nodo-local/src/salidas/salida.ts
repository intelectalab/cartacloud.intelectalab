import type { Codigo } from '../errores.ts';
import type { Impresora } from '../tipos.ts';
import { enviarPorRed, estadoPorRed } from './red.ts';
import { enviarAlSistema, estadoEnElSistema } from './sistema.ts';

export type EstadoDeImpresora =
  'sin_comprobar' | 'lista' | 'sin_papel' | 'abierta' | 'sin_respuesta';
export interface Esperas {
  conexionMs: number;
  estadoMs: number;
  impresionMs: number;
}
export const ESPERAS: Esperas = { conexionMs: 3000, estadoMs: 500, impresionMs: 10_000 };

export class FalloDeImpresion extends Error {
  codigo: Codigo;

  constructor(codigo: Codigo) {
    super(codigo);
    this.codigo = codigo;
  }
}

export const enviarA = (
  impresora: Impresora,
  bytes: Buffer,
  alEmpezar: () => void,
  esperas: Esperas,
): Promise<void> =>
  impresora.conexion === 'red'
    ? enviarPorRed(impresora, bytes, alEmpezar, esperas)
    : enviarAlSistema(impresora, bytes, alEmpezar, esperas);

export const estadoDe = (impresora: Impresora, esperas: Esperas): Promise<EstadoDeImpresora> =>
  impresora.conexion === 'red' ? estadoPorRed(impresora, esperas) : estadoEnElSistema(impresora);
