import type { Boton } from '@cartacloud/contenido-sitio';
import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { useSitio } from './datos';
import { hay } from './util';

export const DESTINO_DE_DEMO = '#demo';

export function Ir({
  destino,
  className,
  children,
  alIr,
}: {
  destino: string;
  className?: string;
  children: ReactNode;
  alIr?: () => void;
}) {
  const { pedirDemo } = useSitio();
  if (destino === DESTINO_DE_DEMO) {
    return (
      <a
        className={className}
        href="/contacto"
        onClick={(evento) => {
          if (evento.ctrlKey || evento.metaKey || evento.shiftKey) return;
          evento.preventDefault();
          alIr?.();
          pedirDemo();
        }}
      >
        {children}
      </a>
    );
  }
  if (destino.startsWith('/')) {
    return (
      <Link className={className} to={destino} onClick={alIr}>
        {children}
      </Link>
    );
  }
  return (
    <a className={className} href={destino} rel="noopener">
      {children}
    </a>
  );
}

export function Botones({ botones }: { botones: readonly Boton[] | null | undefined }) {
  const validos = (botones ?? []).filter((boton) => hay(boton.texto) && hay(boton.destino));
  if (validos.length === 0) return null;
  return (
    <div className="botones">
      {validos.map(({ texto, destino }, i) => (
        <Ir
          key={`${String(texto)}${String(destino)}`}
          destino={destino ?? ''}
          className={`boton ${i === 0 ? 'boton-fuerte' : 'boton-suave'}`}
        >
          {texto}
        </Ir>
      ))}
    </div>
  );
}
