import { CircleAlert } from 'lucide-react';
import type { ProblemaDeApi } from '../api/problema';

const enTiempo = (segundos: number): string => {
  if (segundos < 60) return `${String(segundos)} ${segundos === 1 ? 'segundo' : 'segundos'}`;
  const minutos = Math.ceil(segundos / 60);
  return `${String(minutos)} ${minutos === 1 ? 'minuto' : 'minutos'}`;
};

export function AvisoDeProblema({ problema }: { problema: ProblemaDeApi | null }) {
  if (problema === null) return null;
  return (
    <div className="problema" role="alert">
      <CircleAlert size={18} aria-hidden />
      <span>
        {problema.espera === undefined
          ? problema.detalle
          : `Hiciste demasiados intentos. Prueba otra vez en ${enTiempo(problema.espera)}.`}
        {problema.referencia !== undefined && ` Código para soporte: ${problema.referencia}.`}
      </span>
    </div>
  );
}
