import type { Ajustes, OpcionDeMenu } from '@cartacloud/contenido-sitio';
import { ChevronDown, LogIn, Menu, MessageCircle, Moon, Sun, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useLocation } from 'react-router';
import logoClaro from '@panel/imagenes/logo-claro.png';
import logoOscuro from '@panel/imagenes/logo-oscuro.png';
import { MARCA_DE_FABRICA } from '@panel/marca/marca';
import { variablesDeMarca } from '@panel/marca/variables';
import { Formulario } from './Formulario';
import { Figura } from './iconos';
import { DESTINO_DE_DEMO, Ir } from './Ir';
import { clases, hay } from './util';

const PANEL = (import.meta.env['VITE_PANEL_URL'] as string | undefined) ?? 'http://localhost:5190';

const variables = (tema: 'claro' | 'oscuro') =>
  Object.entries(variablesDeMarca(MARCA_DE_FABRICA, tema))
    .map(([nombre, valor]) => `${nombre}:${valor}`)
    .join(';');
const TEMAS = `:root{${variables('claro')}}[data-tema=oscuro]{${variables('oscuro')}}`;

export const Colores = () => <style dangerouslySetInnerHTML={{ __html: TEMAS }} />;

const Logo = () => (
  <>
    <img className="logo logo-de-dia" src={logoClaro} alt="CartaCloud" />
    <img className="logo logo-de-noche" src={logoOscuro} alt="CartaCloud" />
  </>
);

function CambiarTema() {
  return (
    <button
      type="button"
      className="redondo"
      aria-label="Cambiar entre tema claro y oscuro"
      title="Cambiar tema"
      onClick={() => {
        const raiz = document.documentElement;
        const nuevo = raiz.dataset['tema'] === 'oscuro' ? 'claro' : 'oscuro';
        raiz.dataset['tema'] = nuevo;
        localStorage.setItem('cartacloud.tema', nuevo);
      }}
    >
      <Moon className="logo-de-dia" size={18} aria-hidden />
      <Sun className="logo-de-noche" size={18} aria-hidden />
    </button>
  );
}

function ConSubmenu({ opcion, alIr }: { opcion: OpcionDeMenu; alIr: () => void }) {
  const caja = useRef<HTMLDivElement>(null);
  const [abierto, setAbierto] = useState(false);
  useEffect(() => {
    if (!abierto) return;
    const alTocar = (evento: PointerEvent) => {
      if (evento.target instanceof Node && caja.current?.contains(evento.target) !== true)
        setAbierto(false);
    };
    document.addEventListener('pointerdown', alTocar);
    return () => {
      document.removeEventListener('pointerdown', alTocar);
    };
  }, [abierto]);
  const cerrar = () => {
    setAbierto(false);
    alIr();
  };
  return (
    <div
      ref={caja}
      className={clases('submenu', abierto && 'abierto')}
      onKeyDown={(evento) => {
        if (evento.key !== 'Escape' || !abierto) return;
        evento.stopPropagation();
        setAbierto(false);
        caja.current?.querySelector('button')?.focus();
      }}
    >
      <button
        type="button"
        aria-expanded={abierto}
        onClick={() => {
          setAbierto(!abierto);
        }}
      >
        {opcion.texto}
        <ChevronDown size={16} aria-hidden />
      </button>
      {abierto && (
        <div className="submenu-lista">
          {(opcion.hijos ?? []).map(({ texto, detalle, icono, destino }) => (
            <Ir key={`${String(texto)}${String(destino)}`} destino={destino ?? '/'} alIr={cerrar}>
              <Figura nombre={icono} />
              <span>
                <b>{texto}</b>
                {hay(detalle) && <small>{detalle}</small>}
              </span>
            </Ir>
          ))}
          {hay(opcion.destino) && (
            <Ir destino={opcion.destino} className="submenu-todo" alIr={cerrar}>
              Ver todas las funciones
            </Ir>
          )}
        </div>
      )}
    </div>
  );
}

export function Cabecera({ ajustes }: { ajustes: Ajustes | null }) {
  const { pathname } = useLocation();
  const [abierto, setAbierto] = useState(false);
  const cerrar = () => {
    setAbierto(false);
  };
  const aviso = ajustes?.confirmado?.promociones === true ? ajustes.aviso : null;
  return (
    <>
      {hay(aviso?.texto) && (
        <div className="franja">
          <span>{aviso.texto}</span>
          {hay(aviso.boton) && <Ir destino={aviso.destino ?? DESTINO_DE_DEMO}>{aviso.boton}</Ir>}
        </div>
      )}
      <header
        className={clases('cabecera', abierto && 'abierta')}
        onKeyDown={(evento) => {
          if (evento.key === 'Escape') cerrar();
        }}
      >
        <Ir destino="/" className="cabecera-logo" alIr={cerrar}>
          <Logo />
        </Ir>
        <nav id="menu" aria-label="Principal">
          {(ajustes?.menu ?? []).map((opcion) =>
            (opcion.hijos ?? []).length > 0 ? (
              <ConSubmenu key={opcion.texto} opcion={opcion} alIr={cerrar} />
            ) : (
              <Ir
                key={opcion.texto}
                destino={opcion.destino ?? '/'}
                className={clases(pathname === opcion.destino && 'actual')}
                alIr={cerrar}
              >
                {opcion.texto}
              </Ir>
            ),
          )}
          <a className="solo-en-menu" href={`${PANEL}/ingresar`}>
            {ajustes?.botones?.ingresar ?? 'Ingresar'}
          </a>
        </nav>
        <div className="cabecera-acciones">
          <CambiarTema />
          <a className="ingresar" href={`${PANEL}/ingresar`}>
            <LogIn size={17} aria-hidden />
            {ajustes?.botones?.ingresar ?? 'Ingresar'}
          </a>
          <Ir destino={DESTINO_DE_DEMO} className="boton boton-fuerte boton-chico" alIr={cerrar}>
            {ajustes?.botones?.demo ?? 'Pedir demo'}
          </Ir>
          <button
            type="button"
            className="redondo hamburguesa"
            aria-label={abierto ? 'Cerrar el menú' : 'Abrir el menú'}
            aria-expanded={abierto}
            aria-controls="menu"
            onClick={() => {
              setAbierto(!abierto);
            }}
          >
            {abierto ? <X size={20} aria-hidden /> : <Menu size={20} aria-hidden />}
          </button>
        </div>
      </header>
    </>
  );
}

export function Pie({ ajustes }: { ajustes: Ajustes | null }) {
  const { whatsapp, correo, ciudad } = ajustes?.contacto ?? {};
  return (
    <footer className="pie">
      <div className="ancho pie-arriba">
        <div className="pie-marca">
          <img className="logo" src={logoOscuro} alt="CartaCloud" />
          {hay(ajustes?.lema) && <p>{ajustes.lema}</p>}
          {hay(ciudad) && <p>{ciudad}</p>}
          {hay(correo) && <a href={`mailto:${correo}`}>{correo}</a>}
        </div>
        {(ajustes?.pie ?? []).map(({ titulo, enlaces }) => (
          <div key={titulo}>
            <h2>{titulo}</h2>
            <ul>
              {(enlaces ?? []).map(({ texto, destino }) => (
                <li key={`${String(texto)}${String(destino)}`}>
                  <Ir destino={destino ?? '/'}>{texto}</Ir>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
      {hay(whatsapp) && (
        <a
          className="whatsapp"
          href={`https://wa.me/${whatsapp.replace(/\D/g, '')}`}
          aria-label="Escribir por WhatsApp"
        >
          <MessageCircle size={24} aria-hidden />
        </a>
      )}
    </footer>
  );
}

export function PanelDeDemo({ alCerrar }: { alCerrar: () => void }) {
  const panel = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const dialogo = panel.current;
    dialogo?.showModal();
    dialogo?.querySelector('input')?.focus();
    return () => {
      dialogo?.close();
    };
  }, []);
  return (
    <dialog
      ref={panel}
      className="lateral"
      aria-labelledby="titulo-de-demo"
      onCancel={(evento) => {
        evento.preventDefault();
        alCerrar();
      }}
      onPointerDown={(evento) => {
        if (evento.target === panel.current) alCerrar();
      }}
    >
      <div>
        <header>
          <h2 id="titulo-de-demo">Pide tu demo</h2>
          <button type="button" className="redondo" aria-label="Cerrar" onClick={alCerrar}>
            <X size={20} aria-hidden />
          </button>
        </header>
        <Formulario origen="panel" />
      </div>
    </dialog>
  );
}
