const enteros = new Intl.NumberFormat('en-US');
const FORMATO = /^(\d{0,7})(?:[.,](\d{0,2}))?$/;

export function soles(centimos: number): string {
  const texto = String(Math.abs(centimos)).padStart(3, '0');
  return `${centimos < 0 ? '-' : ''}S/ ${enteros.format(BigInt(texto.slice(0, -2)))}.${texto.slice(-2)}`;
}

export function aCentimos(texto: string): number | null {
  const partes = FORMATO.exec(texto.trim());
  if (partes === null || !/\d/.test(texto)) return null;
  const [, entero = '', decimales = ''] = partes;
  return Number(`${entero}${decimales.padEnd(2, '0')}`);
}

export const comoTexto = (centimos: number): string => {
  const texto = String(centimos).padStart(3, '0');
  const decimales = texto.slice(-2);
  return `${texto.slice(0, -2)}${decimales === '00' ? '' : `.${decimales}`}`;
};

export const admiteTecla = (texto: string): boolean => FORMATO.test(texto);
