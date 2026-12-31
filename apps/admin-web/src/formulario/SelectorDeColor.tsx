import { useRef, useState } from 'react';
import { Flotante } from '../componentes/Flotante';
import { esColor, normalizarColor } from '../marca/contraste';
import { aTono, desdeTono, type Tono } from '../marca/tono';

const CONTROLES: { parte: keyof Tono; nombre: string; maximo: number }[] = [
  { parte: 'tono', nombre: 'Tono', maximo: 360 },
  { parte: 'intensidad', nombre: 'Intensidad', maximo: 100 },
  { parte: 'claridad', nombre: 'Claridad', maximo: 100 },
];

function fondoDe(parte: keyof Tono, tono: Tono, maximo: number): string {
  const paradas = Array.from({ length: 7 }, (_, i) =>
    desdeTono({ ...tono, [parte]: (maximo / 6) * i }),
  );
  return `linear-gradient(90deg, ${paradas.join(', ')})`;
}

export function SelectorDeColor({
  id,
  nombre,
  valor,
  alCambiar,
}: {
  id: string;
  nombre: string;
  valor: string;
  alCambiar: (color: string) => void;
}) {
  const ancla = useRef<HTMLDivElement>(null);
  const [abierto, setAbierto] = useState(false);
  const [texto, setTexto] = useState<string | null>(null);
  const [tono, setTono] = useState<Tono>(() => aTono(valor));
  const actual = desdeTono(tono) === normalizarColor(valor) ? tono : aTono(valor);

  return (
    <div className="color" ref={ancla}>
      <button
        type="button"
        className="color-muestra"
        style={{ background: valor }}
        aria-label={`Elegir ${nombre.toLowerCase()}`}
        aria-expanded={abierto}
        onClick={() => {
          setAbierto(!abierto);
        }}
      />
      <input
        id={id}
        type="text"
        spellCheck={false}
        value={texto ?? valor}
        aria-invalid={(texto !== null && !esColor(texto)) || undefined}
        onChange={(evento) => {
          setTexto(evento.target.value);
          if (esColor(evento.target.value)) alCambiar(normalizarColor(evento.target.value));
        }}
        onBlur={() => {
          setTexto(null);
        }}
      />
      {abierto && (
        <Flotante
          ancla={ancla}
          alCerrar={() => {
            setAbierto(false);
          }}
        >
          <div className="color-panel">
            {CONTROLES.map(({ parte, nombre: etiqueta, maximo }) => (
              <label key={parte}>
                {etiqueta}
                <input
                  type="range"
                  min={0}
                  max={maximo}
                  value={actual[parte]}
                  style={{ background: fondoDe(parte, actual, maximo) }}
                  onChange={(evento) => {
                    const nuevo = { ...actual, [parte]: Number(evento.target.value) };
                    setTono(nuevo);
                    alCambiar(desdeTono(nuevo));
                  }}
                />
              </label>
            ))}
          </div>
        </Flotante>
      )}
    </div>
  );
}
