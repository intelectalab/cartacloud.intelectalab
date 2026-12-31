import { ArrowUpRight, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { useConFiltros } from '../estructura/filtros';
import { Informacion } from './Informacion';

export function Tarjeta({
  titulo,
  explica,
  accion,
  children,
}: {
  titulo: string;
  explica?: ReactNode;
  accion?: ReactNode;
  children: ReactNode;
}) {
  return (
    <section className="tarjeta">
      <header className="tarjeta-cabeza">
        <h2>{titulo}</h2>
        {explica !== undefined && <Informacion sobre={titulo}>{explica}</Informacion>}
        {accion !== undefined && <div className="tarjeta-accion">{accion}</div>}
      </header>
      <div className="tarjeta-cuerpo">{children}</div>
    </section>
  );
}

export interface Cifra {
  nombre: string;
  explica: string;
  destino: string;
  valor?: ReactNode;
  icono: LucideIcon;
}

export function Cifras({ cifras }: { cifras: readonly Cifra[] }) {
  const conFiltros = useConFiltros();
  return (
    <div className="cifras">
      {cifras.map(({ nombre, explica, destino, valor, icono: Icono }) => (
        <div key={nombre} className="cifra">
          <div className="cifra-nombre">
            <Icono size={17} aria-hidden />
            <Link to={conFiltros(destino)}>{nombre}</Link>
            <Informacion sobre={nombre}>{explica}</Informacion>
          </div>
          <div className="cifra-valor">
            {valor ?? (
              <span className="sin-dato">
                <span aria-hidden>–</span>
                <span className="solo-lector">Sin datos todavía</span>
              </span>
            )}
            <ArrowUpRight size={17} aria-hidden />
          </div>
        </div>
      ))}
    </div>
  );
}
