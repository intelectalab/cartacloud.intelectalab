import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { useConFiltros } from './filtros';

export function Volver({
  destino,
  nombre,
  children,
}: {
  destino: string;
  nombre: string;
  children: ReactNode;
}) {
  const conFiltros = useConFiltros();
  return (
    <>
      <Link className="volver" to={conFiltros(destino)}>
        <ArrowLeft size={17} aria-hidden />
        {nombre}
      </Link>
      {children}
    </>
  );
}
