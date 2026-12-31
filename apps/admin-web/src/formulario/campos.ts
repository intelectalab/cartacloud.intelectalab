import type { NombreDeRecurso } from '../recursos/recursos';
import type { Opcion } from '../componentes/ListaDesplegable';
import { esDia } from '../util/fechas';
import {
  comoComponentes,
  comoEfectos,
  elegidosEn,
  escribirComponentes,
  escribirEfectos,
  escribirElegidos,
} from './compuestos';
import { comoModificadores } from './opciones';

interface Base {
  clave: string;
  etiqueta: string;
  ayuda?: string;
  obligatorio?: boolean;
  mitad?: boolean;
  solo?: 'crear' | 'editar';
  inicial?: string;
  bloqueo?: { si: string; motivo: string };
}

export type DefinicionDeCampo = Base &
  (
    | { tipo: 'texto'; maximo?: number; patron?: { regla: RegExp; mensaje: string } }
    | { tipo: 'parrafo'; maximo: number }
    | { tipo: 'entero'; minimo?: number; maximo?: number; unidad?: string }
    | { tipo: 'decimal'; decimales: 2 | 3; unidad?: string; maximo?: number }
    | { tipo: 'lista'; opciones: readonly Opcion[]; numerica?: boolean }
    | {
        tipo: 'relacion';
        recurso: NombreDeRecurso;
        sinCrear?: boolean;
        acepta?: (fila: Registro, propia: Registro) => boolean;
      }
    | { tipo: 'local'; ninguno: string }
    | { tipo: 'opciones' }
    | { tipo: 'componentes' }
    | { tipo: 'efectos' }
    | { tipo: 'varios'; opciones: readonly Opcion[]; numerica?: boolean }
    | { tipo: 'de_la_lista'; recurso: NombreDeRecurso }
    | { tipo: 'interruptor' }
    | { tipo: 'fecha' }
    | { tipo: 'fecha_hora' }
    | { tipo: 'color' }
    | { tipo: 'imagen' }
  );

export type Borrador = Record<string, string | boolean>;
export type Registro = Record<string, unknown>;
export type Errores = Record<string, string>;

const enLima = new Intl.DateTimeFormat('sv-SE', {
  timeZone: 'America/Lima',
  dateStyle: 'short',
  timeStyle: 'short',
});
const DESFASE_DE_LIMA = '-05:00';

export function aEntero(texto: string, decimales: number): number | null {
  const partes = /^(\d*)(?:[.,](\d*))?$/.exec(texto.trim());
  if (partes === null) return null;
  const [, entera = '', fraccion = ''] = partes;
  if ((entera === '' && fraccion === '') || fraccion.length > decimales) return null;
  const valor = Number(`${entera}${fraccion.padEnd(decimales, '0')}`);
  return Number.isSafeInteger(valor) ? valor : null;
}

export function deEntero(valor: number, decimales: number): string {
  const cifras = String(valor).padStart(decimales + 1, '0');
  const fraccion = cifras.slice(-decimales).replace(/0+$/, '');
  return `${cifras.slice(0, -decimales)}${fraccion === '' ? '' : `.${fraccion}`}`;
}

export const comoTexto = (valor: unknown): string =>
  typeof valor === 'string' || typeof valor === 'number' ? String(valor) : '';

export function aBorrador(campos: readonly DefinicionDeCampo[], registro: Registro): Borrador {
  return Object.fromEntries(
    campos.map((campo): [string, string | boolean] => {
      const valor = registro[campo.clave] ?? campo.inicial;
      if (campo.tipo === 'interruptor') return [campo.clave, valor === true];
      if (Array.isArray(valor)) {
        if (campo.tipo === 'componentes') return [campo.clave, escribirComponentes(valor)];
        if (campo.tipo === 'efectos') return [campo.clave, escribirEfectos(valor)];
        return [campo.clave, escribirElegidos(valor)];
      }
      if (campo.tipo === 'decimal' && typeof valor === 'number') {
        return [campo.clave, deEntero(valor, campo.decimales)];
      }
      if (campo.tipo === 'fecha_hora' && typeof valor === 'string' && valor !== '') {
        return [campo.clave, enLima.format(new Date(valor)).replace(' ', 'T')];
      }
      return [campo.clave, comoTexto(valor)];
    }),
  );
}

type Leido = { valor: unknown } | { error: string };

function leerNumero(texto: string, minimo: number, maximo: number, decimales: number): Leido {
  const valor = aEntero(texto, decimales);
  if (valor === null) {
    return {
      error:
        decimales === 0
          ? 'Escribe un número entero.'
          : `Escribe un número con hasta ${String(decimales)} decimales.`,
    };
  }
  const mostrar = (limite: number) =>
    decimales === 0 ? String(limite) : deEntero(limite, decimales);
  if (valor < minimo) return { error: `Escribe ${mostrar(minimo)} o más.` };
  if (valor > maximo) return { error: `Escribe ${mostrar(maximo)} o menos.` };
  return { valor };
}

function leerCampo(campo: DefinicionDeCampo, borrador: Borrador): Leido {
  const crudo = borrador[campo.clave];
  if (campo.tipo === 'interruptor') return { valor: crudo === true };
  const texto = typeof crudo === 'string' ? crudo.trim() : '';
  if (campo.tipo === 'opciones') return comoModificadores(texto);
  if (campo.tipo === 'componentes') return comoComponentes(texto);
  if (campo.tipo === 'efectos') return comoEfectos(texto);
  if (texto === '') return campo.obligatorio ? { error: 'Completa este dato.' } : { valor: null };

  switch (campo.tipo) {
    case 'entero':
      return leerNumero(texto, campo.minimo ?? 0, campo.maximo ?? Number.MAX_SAFE_INTEGER, 0);
    case 'decimal':
      return leerNumero(texto, 0, campo.maximo ?? Number.MAX_SAFE_INTEGER, campo.decimales);
    case 'local':
    case 'relacion':
      return { valor: Number(texto) };
    case 'fecha':
      return esDia(texto) ? { valor: texto } : { error: 'Elige una fecha.' };
    case 'fecha_hora': {
      const [dia = '', hora = ''] = texto.split('T');
      if (!esDia(dia) || !/^\d{2}:\d{2}$/.test(hora)) return { error: 'Elige la fecha y la hora.' };
      return { valor: `${dia}T${hora}:00${DESFASE_DE_LIMA}` };
    }
    case 'texto':
    case 'parrafo':
      if (campo.maximo !== undefined && texto.length > campo.maximo) {
        return { error: `Usa hasta ${String(campo.maximo)} caracteres.` };
      }
      if (campo.tipo === 'texto' && campo.patron && !campo.patron.regla.test(texto)) {
        return { error: campo.patron.mensaje };
      }
      return { valor: texto };
    case 'varios':
      return { valor: campo.numerica ? elegidosEn(texto).map(Number) : elegidosEn(texto) };
    case 'de_la_lista':
      return { valor: elegidosEn(texto).map(Number) };
    case 'lista':
      return { valor: campo.numerica ? Number(texto) : texto };
    default:
      return { valor: texto };
  }
}

export function desdeBorrador(campos: readonly DefinicionDeCampo[], borrador: Borrador) {
  const valores: Registro = {};
  const errores: Errores = {};
  for (const campo of campos) {
    const leido = leerCampo(campo, borrador);
    if ('error' in leido) errores[campo.clave] = leido.error;
    else valores[campo.clave] = leido.valor;
  }
  return { valores, errores };
}

export function errorDelCampo(errores: Errores | undefined, clave: string): string | undefined {
  if (errores === undefined) return undefined;
  const suyo = Object.keys(errores).find(
    (una) => una === clave || una.startsWith(`${clave}.`) || una.endsWith(`.${clave}`),
  );
  return suyo === undefined ? undefined : errores[suyo];
}
