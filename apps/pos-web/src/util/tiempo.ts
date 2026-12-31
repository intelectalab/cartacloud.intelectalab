export function duracion(ms: number): string {
  const minutos = Math.max(0, Math.floor(ms / 60_000));
  if (minutos < 60) return `${String(minutos)} min`;
  const horas = Math.floor(minutos / 60);
  if (horas < 48) return `${String(horas)} h ${String(minutos % 60)} min`;
  return `${String(Math.floor(horas / 24))} días`;
}

export const horaCorta = (fecha: string, zona: string): string =>
  new Intl.DateTimeFormat('es-PE', {
    timeZone: zona,
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).format(new Date(fecha));
