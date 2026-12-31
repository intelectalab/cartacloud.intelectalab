import { ChevronLeft, LogOut, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { NavLink, useLocation } from 'react-router';
import { Iniciales } from '../acceso/Iniciales';
import { useSalir } from '../acceso/salir';
import { Boton } from '../componentes/Boton';
import { Globo } from '../componentes/Globo';
import { useMarca } from '../marca/contexto';
import { clases } from '../util/clases';
import { useConFiltros } from './filtros';
import { PANTALLAS, porGrupo } from './pantallas';
import { puedeVer, useSesion } from './sesion';

const CLAVE = 'cartacloud.menu';
const CONTRAIDO = 'contraido';

export function Menu({ abierto, alCerrar }: { abierto: boolean; alCerrar: () => void }) {
  const { marca, logoDelMenu } = useMarca();
  const sesion = useSesion();
  const { salir, saliendo } = useSalir();
  const conFiltros = useConFiltros();
  const lista = useRef<HTMLElement>(null);
  const [contraido, setContraido] = useState(() => localStorage.getItem(CLAVE) === CONTRAIDO);
  const cambiarAncho = () => {
    localStorage.setItem(CLAVE, contraido ? 'abierto' : CONTRAIDO);
    setContraido(!contraido);
  };
  const accion = contraido ? 'Expandir el menú' : 'Contraer el menú';
  const { pathname } = useLocation();
  useEffect(() => {
    lista.current?.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
  }, [pathname]);
  const visibles = PANTALLAS.filter(
    (pantalla) =>
      !('fueraDelMenu' in pantalla) &&
      puedeVer(sesion, pantalla.id) &&
      (pantalla.id !== 'autoayuda' || sesion.ayudaEncendida),
  );
  return (
    <>
      <div className={clases('velo', abierto && 'visible')} onClick={alCerrar} aria-hidden />
      <aside className={clases('menu', abierto && 'abierto', contraido && CONTRAIDO)}>
        <div className="menu-marca">
          <img className="menu-logo" src={logoDelMenu} alt={marca.nombre} />
          <img className="menu-icono" src={marca.favicon} alt="" />
          <span className="solo-celular">
            <Boton icono={X} nombre="Cerrar el menú" variante="tenue" onClick={alCerrar} />
          </span>
        </div>
        <div className="menu-ancho">
          <Globo texto={accion}>
            <button
              type="button"
              aria-label={accion}
              aria-expanded={!contraido}
              onClick={cambiarAncho}
            >
              <ChevronLeft size={15} aria-hidden />
            </button>
          </Globo>
        </div>
        <nav aria-label="Principal" ref={lista}>
          {porGrupo(visibles).map(([grupo, pantallas]) => (
            <div key={grupo} className="menu-grupo" role="group" aria-label={grupo}>
              <span aria-hidden>{grupo}</span>
              {pantallas.map(({ id, ruta, nombre, icono: Icono }) => (
                <Globo key={id} texto={contraido ? nombre : undefined}>
                  <NavLink to={conFiltros(ruta)} end={ruta === '/'} onClick={alCerrar}>
                    <Icono size={18} aria-hidden />
                    <span className="menu-texto">{nombre}</span>
                  </NavLink>
                </Globo>
              ))}
            </div>
          ))}
        </nav>
        <div className="menu-persona">
          <NavLink to={conFiltros('/cuenta')} onClick={alCerrar} aria-label="Mi cuenta">
            <Iniciales nombre={sesion.nombre} />
            <span>
              <strong>{sesion.nombre}</strong>
              {sesion.rol !== null && <small>{sesion.rol}</small>}
            </span>
          </NavLink>
          <Boton
            icono={LogOut}
            nombre="Cerrar sesión"
            variante="tenue"
            motivo={saliendo ? 'Cerrando sesión' : null}
            onClick={() => {
              void salir();
            }}
          />
        </div>
      </aside>
    </>
  );
}
