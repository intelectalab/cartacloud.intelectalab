import { Minus, TrendingDown, TrendingUp } from 'lucide-react';
import { clases } from '../util/clases';
import { porcentaje } from '../util/formato';

export function Cambio({
  puntosBasicos,
  mejorSiBaja = false,
  frente,
}: {
  puntosBasicos: number;
  mejorSiBaja?: boolean;
  frente: string;
}) {
  const sube = puntosBasicos > 0;
  const Icono = puntosBasicos === 0 ? Minus : sube ? TrendingUp : TrendingDown;
  return (
    <span
      className={clases(
        'cambio',
        puntosBasicos !== 0 && (sube === mejorSiBaja ? 'cambio-mal' : 'cambio-bien'),
      )}
    >
      <Icono size={14} aria-hidden />
      {`${sube ? '+' : ''}${porcentaje(puntosBasicos)}`}
      <span className="solo-lector">{` ${frente}`}</span>
    </span>
  );
}
