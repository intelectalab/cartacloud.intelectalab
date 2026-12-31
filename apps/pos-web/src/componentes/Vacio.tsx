import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export function Vacio({
  icono: Icono,
  titulo,
  children,
}: {
  icono: LucideIcon;
  titulo: string;
  children?: ReactNode;
}) {
  return (
    <div className="vacio">
      <span className="vacio-icono">
        <Icono size={26} strokeWidth={1.6} aria-hidden />
      </span>
      <strong>{titulo}</strong>
      {children !== undefined && <p>{children}</p>}
    </div>
  );
}
