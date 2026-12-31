import { Lock, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { Navigate, NavLink, useNavigate, useParams } from 'react-router';
import { Vacio } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { useConFiltros } from './filtros';
import { porGrupo } from './pantallas';
import { puedeVer, useSesion } from './sesion';

export interface EntradaDelIndice {
  id: string;
  grupo: string;
  nombre: string;
  icono: LucideIcon;
  contenido: ReactNode;
}

export function ConIndice({
  base,
  nombre,
  entradas,
}: {
  base: 'carta' | 'configuracion' | 'personalizacion';
  nombre: string;
  entradas: readonly EntradaDelIndice[];
}) {
  const { seccion } = useParams();
  const sesion = useSesion();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const indice = useRef<HTMLElement>(null);
  useEffect(() => {
    indice.current?.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
  }, [seccion]);
  const visibles = entradas.filter(({ id }) => puedeVer(sesion, `${base}.${id}`));
  const direccion = (id: string) => conFiltros(`/${base}/${id}`);
  const primera = visibles[0];
  if (seccion === undefined && primera) return <Navigate to={direccion(primera.id)} replace />;
  const actual = visibles.find(({ id }) => id === seccion);
  if (actual === undefined && entradas.some(({ id }) => id === seccion)) {
    return <Navigate to="/" replace />;
  }

  return (
    <div className="con-indice">
      <nav ref={indice} className="indice" aria-label={nombre}>
        {porGrupo(visibles).map(([grupo, lista]) => (
          <div key={grupo} role="group" aria-label={grupo}>
            <span aria-hidden>{grupo}</span>
            {lista.map(({ id, nombre: texto, icono: Icono }) => (
              <NavLink key={id} to={direccion(id)}>
                <Icono size={17} aria-hidden />
                {texto}
              </NavLink>
            ))}
          </div>
        ))}
      </nav>
      <div className="indice-celular">
        <ListaDesplegable
          nombre="Sección"
          valor={actual?.id ?? null}
          opciones={visibles.map((entrada) => ({
            valor: entrada.id,
            nombre: entrada.nombre,
            detalle: entrada.grupo,
          }))}
          alElegir={(id) => {
            void navegar(direccion(id));
          }}
        />
      </div>
      <div className="indice-contenido">
        {actual === undefined ? (
          <section className="tarjeta">
            <Vacio icono={Lock} titulo="Esta sección no está disponible">
              Elige otra de la lista.
            </Vacio>
          </section>
        ) : (
          <div key={actual.id}>{actual.contenido}</div>
        )}
      </div>
    </div>
  );
}
