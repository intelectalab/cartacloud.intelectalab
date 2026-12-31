import { Link } from 'react-router';
import { useConFiltros } from '../estructura/filtros';

export interface Grupo {
  nombre: string;
  valor: string;
  detalle: string;
  destino?: string;
}

export function Grupos({ nombre, grupos }: { nombre: string; grupos: readonly Grupo[] }) {
  const conFiltros = useConFiltros();
  return (
    <ul className="grupos" aria-label={nombre}>
      {grupos.map((grupo) => (
        <li key={grupo.nombre}>
          {grupo.destino === undefined ? (
            <span>{grupo.nombre}</span>
          ) : (
            <Link to={conFiltros(grupo.destino)}>{grupo.nombre}</Link>
          )}
          <strong>{grupo.valor}</strong>
          <small>{grupo.detalle}</small>
        </li>
      ))}
    </ul>
  );
}
