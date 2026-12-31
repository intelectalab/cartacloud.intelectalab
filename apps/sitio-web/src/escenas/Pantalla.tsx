import type { ReactNode } from 'react';

export function Pantalla({
  titulo,
  estado,
  children,
}: {
  titulo: string;
  estado?: ReactNode;
  children: ReactNode;
}) {
  return (
    <figure className="pantalla">
      <div className="pantalla-cabeza">
        <b>{titulo}</b>
        {estado}
      </div>
      <div className="pantalla-cuerpo">{children}</div>
      <figcaption>Pantalla de ejemplo con datos inventados</figcaption>
    </figure>
  );
}
