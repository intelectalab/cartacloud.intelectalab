const ZONA = 'America/Lima';
const enteros = new Intl.NumberFormat('en-US');
const fechaYHora = new Intl.DateTimeFormat('es-PE', {
  timeZone: ZONA,
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

function partir(valor: number, cifras: number): { signo: string; entero: string; resto: string } {
  const texto = String(Math.abs(Math.trunc(valor))).padStart(cifras + 1, '0');
  return {
    signo: valor < 0 ? '-' : '',
    entero: enteros.format(BigInt(texto.slice(0, -cifras))),
    resto: texto.slice(-cifras),
  };
}

function sinCeros(valor: number, cifras: number): string {
  const { signo, entero, resto } = partir(valor, cifras);
  const decimales = resto.replace(/0+$/, '');
  return `${signo}${entero}${decimales === '' ? '' : `.${decimales}`}`;
}

export function soles(centimos: number): string {
  const { signo, entero, resto } = partir(centimos, 2);
  return `${signo}S/ ${entero}.${resto}`;
}

export const porcentaje = (puntosBasicos: number): string => `${sinCeros(puntosBasicos, 2)}\u00a0%`;

export const numero = (milesimas: number): string => sinCeros(milesimas, 3);

export function duracion(segundos: number): string {
  if (segundos < 60) return `${String(segundos)} s`;
  const minutos = Math.round(segundos / 60);
  if (minutos < 60) return `${String(minutos)} min`;
  return `${String(Math.floor(minutos / 60))} h ${String(minutos % 60)} min`;
}

export function fechaCorta(fecha: string): string {
  if (/^\d{4}-\d{2}-\d{2}$/.test(fecha)) return fecha.split('-').reverse().join('/');
  return fechaYHora.format(new Date(fecha)).replace(',', '');
}
