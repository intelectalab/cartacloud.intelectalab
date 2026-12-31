import { soles } from '../util/formato';

export function Diferencia({ centimos }: { centimos: number | null }) {
  if (centimos === null) return 'Sin cerrar';
  if (centimos === 0) return <span className="insignia insignia-bien">Cuadra</span>;
  return (
    <span className={`insignia insignia-${centimos < 0 ? 'mal' : 'atencion'}`}>
      {centimos < 0 ? 'Falta' : 'Sobra'} {soles(Math.abs(centimos))}
    </span>
  );
}
