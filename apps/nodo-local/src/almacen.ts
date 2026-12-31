import { createHash } from 'node:crypto';
import { EventEmitter } from 'node:events';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { DatabaseSync, type SQLInputValue } from 'node:sqlite';
import { ErrorDelNodo } from './errores.ts';
import type { Comanda, Configuracion, Cuenta, EstadoDeTrabajo, Objeto, Trabajo } from './tipos.ts';

const ESQUEMA = `
CREATE TABLE IF NOT EXISTS ajuste (clave TEXT PRIMARY KEY, valor TEXT NOT NULL) STRICT;
CREATE TABLE IF NOT EXISTS cuenta (venta_id TEXT PRIMARY KEY, estado TEXT NOT NULL, datos TEXT NOT NULL, cambiada_en INTEGER NOT NULL) STRICT;
CREATE INDEX IF NOT EXISTS ix_cuenta_estado ON cuenta (estado);
CREATE TABLE IF NOT EXISTS operacion (operacion_uuid TEXT PRIMARY KEY, huella TEXT NOT NULL, resultado TEXT NOT NULL, guardada_en INTEGER NOT NULL) STRICT;
CREATE TABLE IF NOT EXISTS comanda (comanda_id TEXT PRIMARY KEY, venta_id TEXT NOT NULL, area_id INTEGER NOT NULL, estado TEXT NOT NULL, datos TEXT NOT NULL, cambio INTEGER NOT NULL, subido INTEGER NOT NULL DEFAULT 0, creada_en INTEGER NOT NULL) STRICT;
CREATE INDEX IF NOT EXISTS ix_comanda_venta ON comanda (venta_id);
CREATE INDEX IF NOT EXISTS ix_comanda_estado ON comanda (estado, creada_en);
CREATE TABLE IF NOT EXISTS trabajo (trabajo_id TEXT PRIMARY KEY, huella TEXT NOT NULL, estado TEXT NOT NULL, comanda_id TEXT, datos TEXT NOT NULL, contenido TEXT NOT NULL, creado_en INTEGER NOT NULL) STRICT;
CREATE INDEX IF NOT EXISTS ix_trabajo_estado ON trabajo (estado);
CREATE INDEX IF NOT EXISTS ix_trabajo_comanda ON trabajo (comanda_id);
CREATE TABLE IF NOT EXISTS impresion (id INTEGER PRIMARY KEY AUTOINCREMENT, trabajo_id TEXT NOT NULL, comanda_id TEXT NOT NULL, intento INTEGER NOT NULL, impresora_id INTEGER NOT NULL, resultado TEXT NOT NULL, error TEXT, ocurrido_en TEXT NOT NULL, subido INTEGER NOT NULL DEFAULT 0) STRICT;
CREATE TABLE IF NOT EXISTS aviso (numero INTEGER PRIMARY KEY AUTOINCREMENT, datos TEXT NOT NULL) STRICT;
CREATE TABLE IF NOT EXISTS pedido_dia (dia TEXT PRIMARY KEY, numero INTEGER NOT NULL) STRICT;
`;
const DIA_MS = 86_400_000;
const DIAS_GUARDADOS = 7;
const AVISOS_GUARDADOS = 2000;

export interface Impresion {
  id: number;
  trabajo_id: string;
  comanda_id: string;
  intento: number;
  impresora_id: number;
  resultado: 'impresa' | 'error' | 'reintento_otra';
  error: string | null;
  ocurrido_en: string;
}
export interface Aviso {
  tipo: 'cuenta' | 'comanda' | 'comanda_lista' | 'trabajo';
  [dato: string]: unknown;
}

const ordenar = (valor: unknown): unknown => {
  if (Array.isArray(valor)) return valor.map(ordenar);
  if (typeof valor !== 'object' || valor === null) return valor;
  return Object.fromEntries(
    Object.entries(valor)
      .sort(([a], [b]) => (a < b ? -1 : 1))
      .map(([clave, dato]) => [clave, ordenar(dato)]),
  );
};
export const huellaDe = (...partes: unknown[]): string =>
  createHash('sha256')
    .update(JSON.stringify(ordenar(partes)))
    .digest('hex');

export class Almacen {
  novedades = new EventEmitter().setMaxListeners(0);
  #base: DatabaseSync;
  #nivel = 0;
  #configuracion: Configuracion | null = null;

  constructor(carpeta: string) {
    mkdirSync(carpeta, { recursive: true, mode: 0o700 });
    this.#base = new DatabaseSync(join(carpeta, 'nodo.sqlite'));
    this.#base.exec(
      'PRAGMA locking_mode = EXCLUSIVE; PRAGMA journal_mode = WAL; PRAGMA synchronous = FULL;',
    );
    this.#base.exec(ESQUEMA);
    this.#configuracion = this.leer('configuracion') as Configuracion | null;
  }

  cerrar(): void {
    this.#base.close();
  }

  enTransaccion<T>(accion: () => T): T {
    if (this.#nivel > 0) return accion();
    this.#base.exec('BEGIN IMMEDIATE');
    this.#nivel++;
    try {
      const resultado = accion();
      this.#base.exec('COMMIT');
      this.#nivel--;
      this.novedades.emit('aviso');
      return resultado;
    } catch (motivo) {
      this.#nivel--;
      this.#base.exec('ROLLBACK');
      throw motivo;
    }
  }

  #filas<T>(sql: string, ...valores: SQLInputValue[]): T[] {
    return this.#base.prepare(sql).all(...valores) as T[];
  }

  #datos<T>(sql: string, ...valores: SQLInputValue[]): T[] {
    return this.#filas<{ datos: string }>(sql, ...valores).map(
      ({ datos }) => JSON.parse(datos) as T,
    );
  }

  #ejecutar(sql: string, ...valores: SQLInputValue[]): number {
    return Number(this.#base.prepare(sql).run(...valores).changes);
  }

  leer(clave: string): unknown {
    const [fila] = this.#filas<{ valor: string }>(
      'SELECT valor FROM ajuste WHERE clave = ?',
      clave,
    );
    return fila ? (JSON.parse(fila.valor) as unknown) : null;
  }

  guardar(clave: string, valor: unknown): void {
    this.#ejecutar(
      'INSERT INTO ajuste VALUES (?, ?) ON CONFLICT (clave) DO UPDATE SET valor = excluded.valor',
      clave,
      JSON.stringify(valor),
    );
  }

  configuracion(): Configuracion {
    if (this.leer('revocado') === true) throw new ErrorDelNodo('nodo_revocado');
    return this.#configuracion ?? this.#sinRegistrar();
  }

  #sinRegistrar(): never {
    throw new ErrorDelNodo('nodo_sin_registrar');
  }

  guardarConfiguracion(configuracion: Configuracion): void {
    this.guardar('configuracion', configuracion);
    this.#configuracion = configuracion;
  }

  olvidarConfiguracion(): void {
    this.#ejecutar("DELETE FROM ajuste WHERE clave = 'configuracion'");
    this.#configuracion = null;
  }

  cuenta(ventaId: string): Cuenta | null {
    return this.#datos<Cuenta>('SELECT datos FROM cuenta WHERE venta_id = ?', ventaId)[0] ?? null;
  }

  cuentas(): Cuenta[] {
    return this.#datos<Cuenta>(
      "SELECT datos FROM cuenta WHERE estado IN ('abierta', 'en_cobro') ORDER BY rowid",
    );
  }

  guardarCuenta(cuenta: Cuenta): Cuenta {
    const nueva = { ...cuenta, version: cuenta.version + 1 };
    this.#ejecutar(
      'INSERT INTO cuenta VALUES (?, ?, ?, ?) ON CONFLICT (venta_id) DO UPDATE SET estado = excluded.estado, datos = excluded.datos, cambiada_en = excluded.cambiada_en',
      nueva.venta_id,
      nueva.estado,
      JSON.stringify(nueva),
      Date.now(),
    );
    this.avisar({ tipo: 'cuenta', cuenta: nueva });
    return nueva;
  }

  siguientePedido(dia: string): number {
    const [fila] = this.#filas<{ numero: number }>(
      'INSERT INTO pedido_dia VALUES (?, 1) ON CONFLICT (dia) DO UPDATE SET numero = numero + 1 RETURNING numero',
      dia,
    );
    return fila?.numero ?? 1;
  }

  operacion(uuid: string): { huella: string; resultado: Objeto } | null {
    const [fila] = this.#filas<{ huella: string; resultado: string }>(
      'SELECT huella, resultado FROM operacion WHERE operacion_uuid = ?',
      uuid,
    );
    return fila ? { huella: fila.huella, resultado: JSON.parse(fila.resultado) as Objeto } : null;
  }

  guardarOperacion(uuid: string, huella: string, resultado: Objeto): void {
    this.#ejecutar(
      'INSERT INTO operacion VALUES (?, ?, ?, ?)',
      uuid,
      huella,
      JSON.stringify(resultado),
      Date.now(),
    );
  }

  comanda(id: string): Comanda | null {
    return this.#datos<Comanda>('SELECT datos FROM comanda WHERE comanda_id = ?', id)[0] ?? null;
  }

  comandasDe(ventaId: string): Comanda[] {
    return this.#datos<Comanda>(
      'SELECT datos FROM comanda WHERE venta_id = ? ORDER BY rowid',
      ventaId,
    );
  }

  comandasEnCocina(): Comanda[] {
    return this.#datos<Comanda>(
      "SELECT datos FROM comanda WHERE estado <> 'entregado' AND creada_en > ? ORDER BY rowid",
      Date.now() - DIA_MS,
    );
  }

  guardarComanda(comanda: Comanda): void {
    this.#ejecutar(
      `INSERT INTO comanda (comanda_id, venta_id, area_id, estado, datos, cambio, creada_en) VALUES (?, ?, ?, ?, ?, 1, ?)
       ON CONFLICT (comanda_id) DO UPDATE SET venta_id = excluded.venta_id, estado = excluded.estado, datos = excluded.datos, cambio = cambio + 1`,
      comanda.comanda_id,
      comanda.venta_id,
      comanda.area_preparacion_id,
      comanda.estado,
      JSON.stringify(comanda),
      Date.now(),
    );
    this.avisar({ tipo: 'comanda', comanda: this.conTrabajo(comanda) });
  }

  conTrabajo(comanda: Comanda): Comanda & { trabajo: Trabajo | null } {
    const [trabajo] = this.#datos<Trabajo>(
      'SELECT datos FROM trabajo WHERE comanda_id = ?',
      comanda.comanda_id,
    );
    return { ...comanda, trabajo: trabajo ?? null };
  }

  trabajo(id: string): { huella: string; datos: Trabajo; contenido: Objeto } | null {
    const [fila] = this.#filas<{ huella: string; datos: string; contenido: string }>(
      'SELECT huella, datos, contenido FROM trabajo WHERE trabajo_id = ?',
      id,
    );
    return fila
      ? {
          huella: fila.huella,
          datos: JSON.parse(fila.datos) as Trabajo,
          contenido: JSON.parse(fila.contenido) as Objeto,
        }
      : null;
  }

  trabajosPor(...estados: EstadoDeTrabajo[]): Trabajo[] {
    return this.#datos<Trabajo>(
      `SELECT datos FROM trabajo WHERE estado IN (${estados.map(() => '?').join(', ')}) ORDER BY rowid`,
      ...estados,
    );
  }

  crearTrabajo(trabajo: Trabajo, huella: string, contenido: Objeto): void {
    this.#ejecutar(
      'INSERT INTO trabajo VALUES (?, ?, ?, ?, ?, ?, ?)',
      trabajo.trabajo_id,
      huella,
      trabajo.estado,
      trabajo.comanda_id,
      JSON.stringify(trabajo),
      JSON.stringify(contenido),
      Date.now(),
    );
  }

  guardarTrabajo(trabajo: Trabajo): Trabajo {
    this.#ejecutar(
      'UPDATE trabajo SET estado = ?, datos = ? WHERE trabajo_id = ?',
      trabajo.estado,
      JSON.stringify(trabajo),
      trabajo.trabajo_id,
    );
    this.avisar({ tipo: 'trabajo', trabajo });
    return trabajo;
  }

  anotarImpresion({
    trabajo_id,
    comanda_id,
    intento,
    impresora_id,
    resultado,
    error,
    ocurrido_en,
  }: Omit<Impresion, 'id'>): void {
    this.#ejecutar(
      'INSERT INTO impresion (trabajo_id, comanda_id, intento, impresora_id, resultado, error, ocurrido_en) VALUES (?, ?, ?, ?, ?, ?, ?)',
      trabajo_id,
      comanda_id,
      intento,
      impresora_id,
      resultado,
      error,
      ocurrido_en,
    );
  }

  porSubir(limite: number): {
    comandas: { comanda: Comanda; cambio: number }[];
    impresiones: Impresion[];
  } {
    const comandas = this.#filas<{ datos: string; cambio: number }>(
      'SELECT datos, cambio FROM comanda WHERE cambio > subido ORDER BY rowid LIMIT ?',
      limite,
    );
    const enEsteEnvio = new Set(
      comandas.map(({ datos }) => (JSON.parse(datos) as Comanda).comanda_id),
    );
    const impresiones = this.#filas<Impresion & { ya_subida: number }>(
      `SELECT i.id, i.trabajo_id, i.comanda_id, i.intento, i.impresora_id, i.resultado, i.error, i.ocurrido_en, c.subido AS ya_subida
       FROM impresion i JOIN comanda c USING (comanda_id) WHERE i.subido = 0 ORDER BY i.id LIMIT ?`,
      limite,
    )
      .filter(({ comanda_id, ya_subida }) => ya_subida > 0 || enEsteEnvio.has(comanda_id))
      .map(({ ya_subida, ...impresion }) => impresion);
    return {
      comandas: comandas.map(({ datos, cambio }) => ({
        comanda: JSON.parse(datos) as Comanda,
        cambio,
      })),
      impresiones,
    };
  }

  marcarSubido({ comandas, impresiones }: ReturnType<Almacen['porSubir']>): void {
    this.enTransaccion(() => {
      for (const { comanda, cambio } of comandas)
        this.#ejecutar(
          'UPDATE comanda SET subido = ? WHERE comanda_id = ?',
          cambio,
          comanda.comanda_id,
        );
      for (const { id } of impresiones)
        this.#ejecutar('UPDATE impresion SET subido = 1 WHERE id = ?', id);
    });
  }

  comandasPorSubir(): number {
    return (
      this.#filas<{ total: number }>(
        'SELECT count(*) AS total FROM comanda WHERE cambio > subido',
      )[0]?.total ?? 0
    );
  }

  avisar(aviso: Aviso): void {
    this.#ejecutar('INSERT INTO aviso (datos) VALUES (?)', JSON.stringify(aviso));
  }

  ultimoAviso(): number {
    return (
      this.#filas<{ seq: number }>("SELECT seq FROM sqlite_sequence WHERE name = 'aviso'")[0]
        ?.seq ?? 0
    );
  }

  avisosDesde(numero: number): { ultimo: number; recargar: boolean; avisos: Objeto[] } {
    const ultimo = this.ultimoAviso();
    const primero =
      this.#filas<{ numero: number | null }>('SELECT min(numero) AS numero FROM aviso')[0]
        ?.numero ?? ultimo + 1;
    if (numero > ultimo || numero < primero - 1) return { ultimo, recargar: true, avisos: [] };
    const filas = this.#filas<{ numero: number; datos: string }>(
      'SELECT numero, datos FROM aviso WHERE numero > ? ORDER BY numero',
      numero,
    );
    return {
      ultimo,
      recargar: false,
      avisos: filas.map((fila) => ({ numero: fila.numero, ...(JSON.parse(fila.datos) as Objeto) })),
    };
  }

  limpiar(ahora = Date.now()): void {
    const limite = ahora - DIAS_GUARDADOS * DIA_MS;
    this.enTransaccion(() => {
      this.#ejecutar('DELETE FROM aviso WHERE numero <= ?', this.ultimoAviso() - AVISOS_GUARDADOS);
      this.#ejecutar('DELETE FROM operacion WHERE guardada_en < ?', limite);
      this.#ejecutar(
        "DELETE FROM cuenta WHERE estado NOT IN ('abierta', 'en_cobro') AND cambiada_en < ?",
        limite,
      );
      this.#ejecutar("DELETE FROM trabajo WHERE estado = 'impreso' AND creado_en < ?", limite);
      this.#ejecutar(
        'DELETE FROM impresion WHERE subido = 1 AND comanda_id IN (SELECT comanda_id FROM comanda WHERE creada_en < ?)',
        limite,
      );
      this.#ejecutar(
        `DELETE FROM comanda WHERE creada_en < ? AND cambio = subido AND comanda_id NOT IN (SELECT comanda_id FROM impresion)
         AND comanda_id NOT IN (SELECT comanda_id FROM trabajo WHERE comanda_id IS NOT NULL)`,
        limite,
      );
    });
  }
}
