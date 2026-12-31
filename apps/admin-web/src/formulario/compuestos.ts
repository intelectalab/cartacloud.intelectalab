import { aEntero, comoTexto, deEntero } from './campos';

export interface CambioEscrito {
  plato: string;
  recargo: string;
}

export interface ComponenteEscrito {
  plato: string;
  cantidad: string;
  cambios: CambioEscrito[];
}

export interface EfectoEscrito {
  insumo: string;
  sentido: 'suma' | 'quita';
  cantidad: string;
}

type Leido<T> = { valor: T } | { error: string };
type Registro = Record<string, unknown>;

const RECARGO_MAXIMO = 10000000;
const CANTIDAD_MAXIMA = 50;
const EFECTO_MAXIMO = 1000000000;
export const COMPONENTE_VACIO: ComponenteEscrito = { plato: '', cantidad: '1', cambios: [] };
export const EFECTO_VACIO: EfectoEscrito = { insumo: '', sentido: 'suma', cantidad: '' };

const filasDe = (valor: unknown): Registro[] => (Array.isArray(valor) ? (valor as Registro[]) : []);

export const elegidosEn = (texto: string): string[] => (texto === '' ? [] : texto.split(','));

export const leerComponentes = (texto: string): ComponenteEscrito[] =>
  texto === '' ? [COMPONENTE_VACIO] : (JSON.parse(texto) as ComponenteEscrito[]);

export const leerEfectos = (texto: string): EfectoEscrito[] =>
  texto === '' ? [] : (JSON.parse(texto) as EfectoEscrito[]);

export const escribirElegidos = (valor: readonly unknown[]): string =>
  valor.map(comoTexto).join(',');

export function escribirComponentes(valor: unknown): string {
  const escritos = filasDe(valor).map(
    ({ producto_id, cantidad_mil, sustitutos }): ComponenteEscrito => ({
      plato: comoTexto(producto_id),
      cantidad: deEntero(Number(cantidad_mil), 3),
      cambios: filasDe(sustitutos).map((uno) => ({
        plato: comoTexto(uno['producto_id']),
        recargo: uno['recargo_cent'] === 0 ? '' : deEntero(Number(uno['recargo_cent']), 2),
      })),
    }),
  );
  return escritos.length === 0 ? '' : JSON.stringify(escritos);
}

export function escribirEfectos(valor: unknown): string {
  const escritos = filasDe(valor).map(({ insumo_id, delta_mil }): EfectoEscrito => ({
    insumo: comoTexto(insumo_id),
    sentido: Number(delta_mil) < 0 ? 'quita' : 'suma',
    cantidad: deEntero(Math.abs(Number(delta_mil)), 3),
  }));
  return escritos.length === 0 ? '' : JSON.stringify(escritos);
}

export function comoComponentes(texto: string): Leido<unknown[]> {
  const vistos = new Set<string>();
  const valor = [];
  for (const { plato, cantidad, cambios } of leerComponentes(texto)) {
    if (plato === '') return { error: 'Elige cada plato del combo.' };
    if (vistos.has(plato)) return { error: 'Un plato está repetido. Cambia su cantidad.' };
    vistos.add(plato);
    const unidades = aEntero(cantidad, 0);
    if (unidades === null || unidades < 1 || unidades > CANTIDAD_MAXIMA) {
      return { error: `La cantidad de cada plato va de 1 a ${String(CANTIDAD_MAXIMA)}.` };
    }
    const deEste = new Set([plato]);
    const sustitutos = [];
    for (const cambio of cambios) {
      if (cambio.plato === '') return { error: 'Elige el plato de cada cambio.' };
      if (deEste.has(cambio.plato)) return { error: 'Un cambio está repetido.' };
      deEste.add(cambio.plato);
      const recargo = cambio.recargo.trim() === '' ? 0 : aEntero(cambio.recargo, 2);
      if (recargo === null || recargo > RECARGO_MAXIMO) {
        return { error: 'Revisa el recargo de los cambios.' };
      }
      sustitutos.push({ producto_id: Number(cambio.plato), recargo_cent: recargo });
    }
    valor.push({ producto_id: Number(plato), cantidad: unidades, sustitutos });
  }
  return { valor };
}

export function comoEfectos(texto: string): Leido<unknown[]> {
  const vistos = new Set<string>();
  const valor = [];
  for (const { insumo, sentido, cantidad } of leerEfectos(texto)) {
    if (insumo === '') return { error: 'Elige cada insumo.' };
    if (vistos.has(insumo)) return { error: 'Un insumo está repetido.' };
    vistos.add(insumo);
    const milesimas = aEntero(cantidad, 3);
    if (milesimas === null || milesimas === 0 || milesimas > EFECTO_MAXIMO) {
      return { error: 'Escribe cuánto suma o quita cada insumo, con hasta 3 decimales.' };
    }
    valor.push({
      insumo_id: Number(insumo),
      delta_mil: sentido === 'suma' ? milesimas : -milesimas,
    });
  }
  return { valor };
}
