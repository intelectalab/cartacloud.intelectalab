import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createBrowserRouter } from 'react-router';
import { crearAlmacenDeToken } from './acceso/token';
import { crearCliente } from './api/cliente';
import { RUTAS_LISTAS } from './api/rutas';
import './estilos/letras.css';
import './estilos/base.css';
import './estilos/estructura.css';
import './estilos/componentes.css';
import './estilos/pantallas.css';
import './estilos/graficos.css';
import './estilos/acceso.css';
import './estilos/personal.css';
import './estilos/eventos.css';
import './estilos/canales.css';
import './estilos/cadena.css';
import { Panel } from './Panel';
import { RUTAS_DEL_PANEL } from './rutas';

const almacen = crearAlmacenDeToken(sessionStorage);
const cliente = crearCliente({
  base: '',
  obtenerToken: almacen.leer,
  alPerderSesion: almacen.olvidar,
});
const enrutador = createBrowserRouter(RUTAS_DEL_PANEL);
const raiz = document.getElementById('raiz');

if (raiz !== null) {
  createRoot(raiz).render(
    <StrictMode>
      <Panel api={{ cliente, listas: RUTAS_LISTAS }} almacen={almacen} enrutador={enrutador} />
    </StrictMode>,
  );
}
