import { Iniciales } from '@panel/acceso/Iniciales';
import { useSalir } from '@panel/acceso/salir';
import { ContextoDeAyuda } from '@panel/ayuda/contexto';
import { Guia } from '@panel/ayuda/Guia';
import { Boton } from '@panel/componentes/Boton';
import { PanelLateral } from '@panel/componentes/Dialogo';
import { Globo } from '@panel/componentes/Globo';
import { AnchoDelMenu, useMenuContraido } from '@panel/estructura/AnchoDelMenu';
import { useSesion } from '@panel/estructura/sesion';
import { useMarca } from '@panel/marca/contexto';
import { clases } from '@panel/util/clases';
import { CircleHelp, LogOut, Menu, Moon, Sun, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { NavLink, Outlet, ScrollRestoration, useLocation } from 'react-router';
import { pantallaDe, PANTALLAS } from './pantallas';

export function Estructura() {
  const { pathname } = useLocation();
  const { marca, tema, cambiarTema, logoDelMenu } = useMarca();
  const sesion = useSesion();
  const { salir, saliendo } = useSalir();
  const [menu, setMenu] = useState(false);
  const { contraido, cambiarAncho } = useMenuContraido();
  const [ayuda, setAyuda] = useState(false);
  const pantalla = pantallaDe(pathname);
  const guia = pantalla?.guia;
  const abrirAyuda = useCallback(() => {
    setAyuda(true);
  }, []);
  const cerrarMenu = () => {
    setMenu(false);
  };

  useEffect(() => {
    document.title = `${pantalla?.nombre ?? 'Página no encontrada'} | Equipo CartaCloud`;
  }, [pantalla]);

  return (
    <ContextoDeAyuda value={guia === undefined ? null : abrirAyuda}>
      <a className="saltar" href="#contenido">
        Ir al contenido
      </a>
      <div className="estructura">
        <div className={clases('velo', menu && 'visible')} onClick={cerrarMenu} aria-hidden />
        <aside className={clases('menu', menu && 'abierto', contraido && 'contraido')}>
          <div className="menu-marca">
            <img className="menu-logo" src={logoDelMenu} alt={marca.nombre} />
            <img className="menu-icono" src={marca.favicon} alt="" />
            <span className="solo-celular">
              <Boton icono={X} nombre="Cerrar el menú" variante="tenue" onClick={cerrarMenu} />
            </span>
          </div>
          <AnchoDelMenu contraido={contraido} alCambiar={cambiarAncho} />
          <nav aria-label="Principal">
            <div className="menu-grupo" role="group" aria-label="Equipo CartaCloud">
              <span aria-hidden>Equipo CartaCloud</span>
              {PANTALLAS.map(({ id, ruta, nombre, icono: Icono }) => (
                <Globo key={id} texto={contraido ? nombre : undefined}>
                  <NavLink to={ruta} onClick={cerrarMenu}>
                    <Icono size={18} aria-hidden />
                    <span className="menu-texto">{nombre}</span>
                  </NavLink>
                </Globo>
              ))}
            </div>
          </nav>
          <div className="menu-persona">
            <div className="menu-equipo">
              <Iniciales nombre={sesion.nombre} />
              <strong>{sesion.nombre}</strong>
            </div>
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
        <div className="principal">
          <header className="barra">
            <span className="solo-celular">
              <Boton
                icono={Menu}
                nombre="Abrir el menú"
                variante="tenue"
                onClick={() => {
                  setMenu(true);
                }}
              />
            </span>
            <h1>{pantalla?.nombre ?? 'Página no encontrada'}</h1>
            <div className="barra-acciones">
              <Boton
                icono={tema === 'claro' ? Moon : Sun}
                nombre={tema === 'claro' ? 'Usar tema oscuro' : 'Usar tema claro'}
                variante="tenue"
                onClick={cambiarTema}
              />
              {guia !== undefined && (
                <Boton
                  icono={CircleHelp}
                  nombre="Ayuda de esta pantalla"
                  variante="tenue"
                  onClick={abrirAyuda}
                />
              )}
            </div>
          </header>
          <main id="contenido" tabIndex={-1}>
            <div key={pathname} className="lienzo">
              <Outlet />
            </div>
          </main>
        </div>
      </div>
      {ayuda && guia !== undefined && (
        <PanelLateral
          titulo={`Guía de ${pantalla?.nombre ?? ''}`}
          alCerrar={() => {
            setAyuda(false);
          }}
        >
          <Guia guia={guia} conProposito />
        </PanelLateral>
      )}
      <ScrollRestoration getKey={({ pathname: ruta }) => ruta} />
    </ContextoDeAyuda>
  );
}
