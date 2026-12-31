import { useId, useState } from 'react';
import { clases } from '../util/clases';
import { porcentaje } from '../util/formato';

export interface Parte {
  nombre: string;
  valor: number;
}

const COLORES = 5;
const SEPARACION = 0.8;
const RADIO = 41;

const claseDe = (i: number) => (i < COLORES ? `serie-${String(i + 1)}` : 'serie-otros');

function agrupar(partes: readonly Parte[]): Parte[] {
  const orden = partes.filter(({ valor }) => valor > 0).sort((a, b) => b.valor - a.valor);
  if (orden.length <= COLORES + 1) return orden;
  const resto = orden.slice(COLORES).reduce((suma, { valor }) => suma + valor, 0);
  return [...orden.slice(0, COLORES), { nombre: 'Otros', valor: resto }];
}

export function Anillo({
  nombre,
  centro,
  partes,
  formato,
}: {
  nombre: string;
  centro: string;
  partes: readonly Parte[];
  formato: (valor: number) => string;
}) {
  const mascara = useId();
  const [activa, setActiva] = useState<string | null>(null);
  const visibles = agrupar(partes);
  const total = visibles.reduce((suma, { valor }) => suma + valor, 0);
  const inicios = visibles.map((_, i) =>
    visibles.slice(0, i).reduce((suma, { valor }) => suma + (valor / total) * 100, 0),
  );
  const elegida = visibles.find((parte) => parte.nombre === activa);
  const atributos = (cual: string) => ({
    onPointerEnter: () => {
      setActiva(cual);
    },
    onPointerLeave: () => {
      setActiva(null);
    },
  });
  return (
    <div className="anillo">
      <div className="anillo-dibujo">
        <svg viewBox="0 0 100 100" aria-hidden>
          <mask id={mascara}>
            <circle className="anillo-aparece" cx="50" cy="50" r={RADIO} pathLength={100} />
          </mask>
          <g mask={`url(#${mascara})`}>
            {visibles.map((parte, i) => {
              const largo = (parte.valor / total) * 100;
              const visible = Math.max(0.6, visibles.length > 1 ? largo - SEPARACION : largo);
              return (
                <circle
                  key={parte.nombre}
                  className={clases(
                    'anillo-parte',
                    claseDe(i),
                    activa === parte.nombre && 'activa',
                    activa !== null && activa !== parte.nombre && 'apagada',
                  )}
                  cx="50"
                  cy="50"
                  r={RADIO}
                  pathLength={100}
                  strokeDasharray={`${visible.toFixed(3)} ${(100 - visible).toFixed(3)}`}
                  strokeDashoffset={-(inicios[i] ?? 0)}
                  {...atributos(parte.nombre)}
                />
              );
            })}
          </g>
        </svg>
        <div className="anillo-centro" aria-hidden>
          <strong>{formato(elegida?.valor ?? total)}</strong>
          <span>{elegida?.nombre ?? centro}</span>
        </div>
      </div>
      <ul className="anillo-leyenda" aria-label={nombre}>
        {visibles.map((parte, i) => (
          <li
            key={parte.nombre}
            tabIndex={0}
            className={clases(activa !== null && activa !== parte.nombre && 'apagada')}
            {...atributos(parte.nombre)}
            onFocus={() => {
              setActiva(parte.nombre);
            }}
            onBlur={() => {
              setActiva(null);
            }}
          >
            <i className={claseDe(i)} aria-hidden />
            <span>{parte.nombre}</span>
            <strong>{porcentaje(Math.round((parte.valor / total) * 1000) * 10)}</strong>
            <span className="solo-lector">{formato(parte.valor)}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

export function AnilloDeAvance({ hecho, total }: { hecho: number; total: number }) {
  const parte = total === 0 ? 0 : (hecho / total) * 100;
  return (
    <span className="avance">
      <svg viewBox="0 0 36 36" aria-hidden>
        <circle cx="18" cy="18" r="15" />
        <circle
          className="avance-hecho"
          cx="18"
          cy="18"
          r="15"
          pathLength={100}
          strokeDasharray={`${parte.toFixed(2)} 100`}
        />
      </svg>
      <span>{`${String(hecho)} de ${String(total)}`}</span>
    </span>
  );
}
