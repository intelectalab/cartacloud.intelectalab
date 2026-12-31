import { ArrowRight, Lock } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Navigate, Outlet, ScrollRestoration, useLocation, useNavigate } from 'react-router';
import { ContextoDeAyuda } from '../ayuda/contexto';
import { Guia } from '../ayuda/Guia';
import { GUIAS } from '../ayuda/guias';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { Vacio } from '../componentes/Estados';
import { useMarca } from '../marca/contexto';
import { Barra } from './Barra';
import { Menu } from './Menu';
import { pantallaDe, PANTALLAS } from './pantallas';
import { puedeVer, useSesion } from './sesion';

export function Estructura() {
  const { pathname } = useLocation();
  const navegar = useNavigate();
  const { marca } = useMarca();
  const sesion = useSesion();
  const [menu, setMenu] = useState(false);
  const [ayuda, setAyuda] = useState(false);
  const pantalla = pantallaDe(pathname);
  const permitida = pantalla === undefined || puedeVer(sesion, pantalla.id);

  const abrirAyuda = useCallback(() => {
    setAyuda(true);
  }, []);
  const cerrarAyuda = () => {
    setAyuda(false);
  };
  const conAyuda = pantalla !== undefined && permitida && sesion.ayudaEncendida;
  const alAbrirAyuda = conAyuda ? abrirAyuda : null;

  useEffect(() => {
    document.title = `${pantalla?.nombre ?? 'Página no encontrada'} | ${marca.nombre}`;
  }, [pantalla, marca.nombre]);

  if (pathname === '/' && !permitida) {
    const primera = PANTALLAS.find(({ id }) => id !== 'autoayuda' && puedeVer(sesion, id));
    return <Navigate to={primera?.ruta ?? '/cuenta'} replace />;
  }

  return (
    <ContextoDeAyuda value={alAbrirAyuda}>
      <a className="saltar" href="#contenido">
        Ir al contenido
      </a>
      <div className="estructura">
        <Menu
          abierto={menu}
          alCerrar={() => {
            setMenu(false);
          }}
        />
        <div className="principal">
          <Barra
            pantalla={pantalla}
            alAbrirMenu={() => {
              setMenu(true);
            }}
            alAbrirAyuda={alAbrirAyuda}
          />
          <main id="contenido" tabIndex={-1}>
            <div key={pathname} className="lienzo">
              {permitida ? (
                <Outlet />
              ) : (
                <section className="tarjeta">
                  <Vacio icono={Lock} titulo="No tienes acceso a esta pantalla">
                    Pide a quien administra tu empresa que revise tu rol.
                  </Vacio>
                </section>
              )}
            </div>
          </main>
        </div>
      </div>
      {ayuda && conAyuda && (
        <PanelLateral
          titulo={`Guía de ${pantalla.nombre}`}
          alCerrar={cerrarAyuda}
          pie={
            <Boton
              icono={ArrowRight}
              onClick={() => {
                cerrarAyuda();
                void navegar('/autoayuda');
              }}
            >
              Ver todas las guías
            </Boton>
          }
        >
          <Guia guia={GUIAS[pantalla.id]} conProposito alNavegar={cerrarAyuda} />
        </PanelLateral>
      )}
      <ScrollRestoration getKey={({ pathname: ruta }) => ruta} />
    </ContextoDeAyuda>
  );
}
