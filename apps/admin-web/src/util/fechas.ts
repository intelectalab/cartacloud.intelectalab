const enLima = new Intl.DateTimeFormat('en-CA', {
  timeZone: 'America/Lima',
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
});

export interface Rango {
  desde: string;
  hasta: string;
}

export const hoyEnLima = (ahora = new Date()): string => enLima.format(ahora);

export function hoyOperativo(horasDeCorte: readonly string[], ahora = new Date()): string {
  const minutos = horasDeCorte.map((hora) => {
    const [horas = 0, resto = 0] = hora.split(':').map(Number);
    return horas * 60 + resto;
  });
  return hoyEnLima(new Date(ahora.getTime() - Math.max(0, ...minutos) * 60_000));
}

const comoFecha = (dia: string): Date => new Date(`${dia}T00:00:00Z`);
const comoDia = (fecha: Date): string => fecha.toISOString().slice(0, 10);

export function esDia(valor: string): boolean {
  const fecha = comoFecha(valor);
  return !Number.isNaN(fecha.getTime()) && comoDia(fecha) === valor;
}

export function sumarDias(dia: string, cantidad: number): string {
  const fecha = comoFecha(dia);
  fecha.setUTCDate(fecha.getUTCDate() + cantidad);
  return comoDia(fecha);
}

export function sumarMeses(mes: string, cantidad: number): string {
  const fecha = comoFecha(`${mes}-01`);
  fecha.setUTCMonth(fecha.getUTCMonth() + cantidad);
  return comoDia(fecha).slice(0, 7);
}

export function rangoDe(periodo: string, hoy: string): Rango {
  if (periodo === '7d') return { desde: sumarDias(hoy, -6), hasta: hoy };
  if (periodo === 'mes') return { desde: `${hoy.slice(0, 7)}-01`, hasta: hoy };
  const [desde = '', hasta = ''] = periodo.split('_');
  if (esDia(desde) && esDia(hasta) && desde <= hasta) return { desde, hasta };
  return { desde: hoy, hasta: hoy };
}

const diaDeLaSemana = (dia: string): number => (comoFecha(dia).getUTCDay() + 6) % 7;

export function diasDelMes(mes: string): string[] {
  const primero = `${mes}-01`;
  const ultimo = sumarDias(`${sumarMeses(mes, 1)}-01`, -1);
  const inicio = sumarDias(primero, -diaDeLaSemana(primero));
  const fin = sumarDias(ultimo, 6 - diaDeLaSemana(ultimo));
  const dias: string[] = [];
  for (let dia = inicio; dia <= fin; dia = sumarDias(dia, 1)) dias.push(dia);
  return dias;
}

export function nombreDelMes(mes: string): string {
  const texto = new Intl.DateTimeFormat('es-PE', {
    timeZone: 'UTC',
    month: 'long',
    year: 'numeric',
  }).format(comoFecha(`${mes}-01`));
  return texto.charAt(0).toUpperCase() + texto.slice(1);
}

export const HORAS_DEL_DIA = Array.from({ length: 48 }, (_, i) => {
  const hora = `${String(Math.floor(i / 2)).padStart(2, '0')}:${i % 2 === 0 ? '00' : '30'}`;
  return { valor: hora, nombre: hora };
});
