import { Check } from 'lucide-react';
import type { GrupoConOpciones } from '../dominio/carta';
import { soles } from '../util/dinero';

const reglaDe = ({ minimo, maximo }: GrupoConOpciones): string => {
  if (minimo === 0) return maximo === 1 ? 'Opcional' : `Hasta ${String(maximo)}`;
  return minimo === maximo ? `Elige ${String(minimo)}` : `De ${String(minimo)} a ${String(maximo)}`;
};

function marcar(grupo: GrupoConOpciones, elegidas: number[], id: number): number[] {
  const delGrupo = grupo.opciones.map((opcion) => opcion.id);
  if (elegidas.includes(id)) return elegidas.filter((otra) => otra !== id);
  if (grupo.maximo === 1) return [...elegidas.filter((otra) => !delGrupo.includes(otra)), id];
  return elegidas.filter((otra) => delGrupo.includes(otra)).length < grupo.maximo
    ? [...elegidas, id]
    : elegidas;
}

export function GrupoDeOpciones({
  grupo,
  elegidas,
  alCambiar,
}: {
  grupo: GrupoConOpciones;
  elegidas: number[];
  alCambiar: (elegidas: number[]) => void;
}) {
  return (
    <fieldset className="grupo">
      <legend>
        {grupo.nombre} <small>{reglaDe(grupo)}</small>
      </legend>
      {grupo.opciones.map((opcion) => (
        <button
          key={opcion.id}
          type="button"
          className="opcion"
          aria-pressed={elegidas.includes(opcion.id)}
          onClick={() => {
            alCambiar(marcar(grupo, elegidas, opcion.id));
          }}
        >
          <Check size={17} aria-hidden />
          <span>{opcion.nombre}</span>
          {opcion.precioCent > 0 && <em>+ {soles(opcion.precioCent)}</em>}
        </button>
      ))}
    </fieldset>
  );
}
