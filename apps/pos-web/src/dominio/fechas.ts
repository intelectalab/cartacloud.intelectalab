const partes = (instante: Date, zona: string) => {
  const formato = new Intl.DateTimeFormat('en-CA', {
    timeZone: zona,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
  });
  const valores = Object.fromEntries(
    formato.formatToParts(instante).map(({ type, value }) => [type, value]),
  );
  const de = (tipo: string) => valores[tipo] ?? '';
  return {
    fecha: `${de('year')}-${de('month')}-${de('day')}`,
    hora: `${de('hour')}:${de('minute')}:${de('second')}`,
  };
};

const UN_DIA = 86_400_000;

export function momentoEn(instante: Date, zona: string): string {
  const { fecha, hora } = partes(instante, zona);
  return `${fecha}T${hora}`;
}

export const fechaEn = (instante: Date, zona: string): string => partes(instante, zona).fecha;

export function diaOperativo(instante: Date, zona: string, horaDeCorte: string): string {
  const { fecha, hora } = partes(instante, zona);
  const corte = horaDeCorte.length === 5 ? `${horaDeCorte}:00` : horaDeCorte;
  return hora < corte
    ? new Date(Date.parse(`${fecha}T00:00:00Z`) - UN_DIA).toISOString().slice(0, 10)
    : fecha;
}
