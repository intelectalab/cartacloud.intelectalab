import type { LucideIcon } from 'lucide-react';
import { useId, type MouseEvent, type ReactNode } from 'react';
import { clases } from '../util/clases';
import { Globo } from './Globo';

interface Propiedades {
  children?: ReactNode;
  icono?: LucideIcon;
  nombre?: string;
  variante?: 'principal' | 'secundario' | 'tenue' | 'peligro';
  motivo?: string | null;
  type?: 'button' | 'submit';
  presionado?: boolean;
  abierto?: boolean;
  onClick?: (evento: MouseEvent<HTMLButtonElement>) => void;
}

export function Boton({
  children,
  icono: Icono,
  nombre,
  variante = 'secundario',
  motivo,
  type = 'button',
  presionado,
  abierto,
  onClick,
}: Propiedades) {
  const id = useId();
  const bloqueado = typeof motivo === 'string';
  const texto = motivo ?? (children === undefined ? nombre : undefined);
  return (
    <Globo texto={texto} id={bloqueado ? id : undefined}>
      <button
        type={bloqueado ? 'button' : type}
        className={clases('boton', `boton-${variante}`, children === undefined && 'boton-icono')}
        aria-label={nombre}
        aria-disabled={bloqueado || undefined}
        aria-describedby={bloqueado ? id : undefined}
        aria-pressed={presionado}
        aria-expanded={abierto}
        onClick={(evento) => {
          if (!bloqueado) onClick?.(evento);
        }}
      >
        {Icono && <Icono size={17} aria-hidden />}
        {children}
      </button>
    </Globo>
  );
}
