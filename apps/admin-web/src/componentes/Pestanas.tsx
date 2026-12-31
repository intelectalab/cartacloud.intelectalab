import { useEffect, useRef, type ReactNode } from 'react';
import { useSearchParams } from 'react-router';

export interface Pestana {
  id: string;
  nombre: string;
  contenido: ReactNode;
}

export function Pestanas({
  nombre,
  pestanas,
  accion,
}: {
  nombre: string;
  pestanas: readonly Pestana[];
  accion?: ReactNode;
}) {
  const [parametros, setParametros] = useSearchParams();
  const pedida = parametros.get('ver');
  const actual = pestanas.find(({ id }) => id === pedida) ?? pestanas[0];
  const lista = useRef<HTMLDivElement>(null);
  const elegida = actual?.id;
  useEffect(() => {
    lista.current
      ?.querySelector('[aria-selected=true]')
      ?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }, [elegida]);
  if (actual === undefined) return null;
  const elegir = (id: string) => {
    setParametros(
      (anteriores) => {
        anteriores.set('ver', id);
        return anteriores;
      },
      { replace: true, preventScrollReset: true },
    );
  };
  return (
    <section className="tarjeta">
      <div ref={lista} className="pestanas" role="tablist" aria-label={nombre}>
        {pestanas.map(({ id, nombre: texto }, i) => (
          <button
            key={id}
            type="button"
            role="tab"
            id={`pestana-${id}`}
            aria-selected={id === actual.id}
            aria-controls={`contenido-${id}`}
            tabIndex={id === actual.id ? 0 : -1}
            onClick={() => {
              elegir(id);
            }}
            onKeyDown={(evento) => {
              const paso = { ArrowRight: 1, ArrowLeft: -1 }[evento.key];
              if (paso === undefined) return;
              const destino = pestanas[(i + paso + pestanas.length) % pestanas.length];
              if (destino === undefined) return;
              elegir(destino.id);
              document.getElementById(`pestana-${destino.id}`)?.focus();
            }}
          >
            {texto}
          </button>
        ))}
      </div>
      <div
        role="tabpanel"
        id={`contenido-${actual.id}`}
        aria-labelledby={`pestana-${actual.id}`}
        className="tarjeta-cuerpo"
      >
        {accion !== undefined && <div className="pestanas-accion">{accion}</div>}
        {actual.contenido}
      </div>
    </section>
  );
}
