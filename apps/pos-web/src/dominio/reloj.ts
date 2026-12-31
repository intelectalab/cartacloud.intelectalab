import type { Reloj } from '../datos/tipos';
import type { Parametros } from '../parametros';

export type EstadoDelReloj = 'bien' | 'avisa' | 'bloquea';

export function estadoDelReloj(
  { desfaseMs, horaVista }: Reloj,
  ahora: number,
  {
    desfaseQueAvisaMs,
    desfaseQueBloqueaMs,
  }: Pick<Parametros, 'desfaseQueAvisaMs' | 'desfaseQueBloqueaMs'>,
): EstadoDelReloj {
  const desfase = Math.max(Math.abs(desfaseMs), horaVista - ahora);
  if (desfase > desfaseQueBloqueaMs) return 'bloquea';
  return desfase > desfaseQueAvisaMs ? 'avisa' : 'bien';
}
