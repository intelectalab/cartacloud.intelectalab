import type { DatosDelSitio } from '@cartacloud/contenido-sitio';
import { StrictMode, useEffect, useState } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { BrowserRouter, MemoryRouter } from 'react-router';
import { traerSitio, type Carga } from './datos';
import './estilos/letras.css';
import '@panel/estilos/base.css';
import './estilos/sitio.css';
import './estilos/escenas.css';
import { Sitio } from './Sitio';
import { conVista, esMensajeDeVista, VISTA_PREVIA, type MensajeDeVista } from './vista';

const PANEL_INTERNO =
  (import.meta.env['VITE_PANEL_INTERNO_URL'] as string | undefined) ?? 'http://localhost:5194';

function useContenido(inicial: DatosDelSitio | null): Carga {
  const [carga, setCarga] = useState<Carga>(inicial ?? 'cargando');
  useEffect(() => {
    traerSitio().then(
      (datos) => {
        if (datos !== null) setCarga(datos);
      },
      () => {
        setCarga((antes) => (antes === 'cargando' ? 'error' : antes));
      },
    );
  }, []);
  return carga;
}

function Publico({ inicial }: { inicial: DatosDelSitio | null }) {
  const carga = useContenido(inicial);
  return (
    <BrowserRouter>
      <Sitio carga={carga} />
    </BrowserRouter>
  );
}

function VistaPrevia() {
  const carga = useContenido(null);
  const [mensaje, setMensaje] = useState<MensajeDeVista | null>(null);
  useEffect(() => {
    const alRecibir = ({ origin, data }: MessageEvent<unknown>) => {
      if (origin === PANEL_INTERNO && esMensajeDeVista(data)) setMensaje(data);
    };
    window.addEventListener('message', alRecibir);
    window.parent.postMessage('cartacloud.lista', PANEL_INTERNO);
    return () => {
      window.removeEventListener('message', alRecibir);
    };
  }, []);
  if (mensaje === null || typeof carga === 'string') return null;
  const { datos, ruta } = conVista(carga, mensaje);
  return (
    <MemoryRouter key={ruta} initialEntries={[ruta]}>
      <Sitio carga={datos} />
    </MemoryRouter>
  );
}

const raiz = document.getElementById('raiz');
const guardado = document.getElementById('contenido-inicial')?.textContent;

if (raiz !== null) {
  if (location.pathname === VISTA_PREVIA) {
    createRoot(raiz).render(<VistaPrevia />);
  } else {
    const inicial = guardado === undefined ? null : (JSON.parse(guardado) as DatosDelSitio);
    const sitio = (
      <StrictMode>
        <Publico inicial={inicial} />
      </StrictMode>
    );
    if (inicial === null) createRoot(raiz).render(sitio);
    else hydrateRoot(raiz, sitio);
  }
}
