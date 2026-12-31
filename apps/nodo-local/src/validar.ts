import { invalido } from './errores.ts';
import type { Objeto } from './tipos.ts';

const UUID = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
const DIA = /^\d{4}-\d{2}-\d{2}$/;

export class Lector {
  #datos: Objeto;
  #ruta: string;

  constructor(datos: unknown, ruta = '') {
    if (typeof datos !== 'object' || datos === null || Array.isArray(datos))
      throw invalido(ruta || 'cuerpo');
    this.#datos = datos as Objeto;
    this.#ruta = ruta;
  }

  #fallo(campo: string) {
    return invalido(this.#ruta === '' ? campo : `${this.#ruta}.${campo}`);
  }

  tiene(campo: string): boolean {
    return this.#datos[campo] !== undefined && this.#datos[campo] !== null;
  }

  texto(campo: string, maximo = 200, minimo = 1): string {
    const valor = this.#datos[campo];
    if (typeof valor !== 'string' || valor.trim().length < minimo || valor.length > maximo)
      throw this.#fallo(campo);
    return valor;
  }

  entero(campo: string, minimo = 0, maximo = Number.MAX_SAFE_INTEGER): number {
    const valor = this.#datos[campo];
    if (!Number.isSafeInteger(valor) || (valor as number) < minimo || (valor as number) > maximo)
      throw this.#fallo(campo);
    return valor as number;
  }

  uuid(campo: string): string {
    const valor = this.#datos[campo];
    if (typeof valor !== 'string' || !UUID.test(valor)) throw this.#fallo(campo);
    return valor.toLowerCase();
  }

  hora(campo: string): string {
    const valor = this.texto(campo, 40);
    if (!valor.includes('T') || Number.isNaN(Date.parse(valor))) throw this.#fallo(campo);
    return new Date(valor).toISOString();
  }

  dia(campo: string): string {
    const valor = this.texto(campo, 10);
    if (!DIA.test(valor)) throw this.#fallo(campo);
    return valor;
  }

  uno<const T extends string>(campo: string, opciones: readonly T[]): T {
    const valor = opciones.find((opcion) => opcion === this.#datos[campo]);
    if (valor === undefined) throw this.#fallo(campo);
    return valor;
  }

  si(campo: string): boolean {
    const valor = this.#datos[campo] ?? false;
    if (typeof valor !== 'boolean') throw this.#fallo(campo);
    return valor;
  }

  opcional<T>(campo: string, leer: (campo: string) => T): T | null {
    return this.tiene(campo) ? leer(campo) : null;
  }

  objeto(campo: string): Objeto | null {
    const valor = this.#datos[campo];
    if (valor === undefined || valor === null) return null;
    if (typeof valor !== 'object' || Array.isArray(valor)) throw this.#fallo(campo);
    return valor as Objeto;
  }

  dentro(campo: string): Lector {
    return new Lector(this.#datos[campo], this.#ruta === '' ? campo : `${this.#ruta}.${campo}`);
  }

  lista<T>(campo: string, leer: (lector: Lector) => T, minimo = 0, maximo = 300): T[] {
    return this.#arreglo(campo, minimo, maximo).map((valor, i) =>
      leer(new Lector(valor, `${campo}.${String(i)}`)),
    );
  }

  textos(campo: string, maximo = 8, largo = 300): string[] {
    return this.#arreglo(campo, 0, maximo).map((_, i, todos) =>
      new Lector({ [campo]: todos[i] }).texto(campo, largo, 0),
    );
  }

  uuids(campo: string): string[] {
    const todos = this.#arreglo(campo, 1, 300);
    return [...new Set(todos.map((valor) => new Lector({ [campo]: valor }).uuid(campo)))];
  }

  #arreglo(campo: string, minimo: number, maximo: number): unknown[] {
    const valor = this.#datos[campo] ?? [];
    if (!Array.isArray(valor) || valor.length < minimo || valor.length > maximo)
      throw this.#fallo(campo);
    return valor;
  }
}
