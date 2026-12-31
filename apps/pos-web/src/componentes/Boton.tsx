import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { clases } from '../util/clases';
import { useAvisar } from './avisar';

interface Propiedades {
  children?: ReactNode;
  icono?: LucideIcon;
  nombre?: string;
  variante?: 'principal' | 'secundario' | 'tenue' | 'peligro';
  grande?: boolean;
  ancho?: boolean;
  motivo?: string | null | undefined;
  presionado?: boolean;
  type?: 'button' | 'submit';
  onClick?: () => void;
}

export function Boton({
  children,
  icono: Icono,
  nombre,
  variante = 'secundario',
  grande,
  ancho,
  motivo,
  presionado,
  type = 'button',
  onClick,
}: Propiedades) {
  const avisar = useAvisar();
  const bloqueado = typeof motivo === 'string';
  return (
    <button
      type={bloqueado ? 'button' : type}
      className={clases(
        'boton',
        `boton-${variante}`,
        children === undefined && 'boton-icono',
        grande && 'boton-grande',
        ancho && 'boton-ancho',
      )}
      aria-label={nombre}
      aria-pressed={presionado}
      aria-disabled={bloqueado || undefined}
      title={motivo ?? (children === undefined ? nombre : undefined)}
      onClick={() => {
        if (bloqueado) avisar('nota', motivo);
        else onClick?.();
      }}
    >
      {Icono && <Icono size={grande ? 22 : 19} aria-hidden />}
      {children}
    </button>
  );
}
