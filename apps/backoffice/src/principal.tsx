import { crearAlmacenDeToken } from '@panel/acceso/token';
import { Panel } from '@panel/Panel';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createBrowserRouter } from 'react-router';
import { crearClienteDelEquipo } from './api';
import '@sitio/estilos/letras.css';
import '@panel/estilos/base.css';
import '@panel/estilos/estructura.css';
import '@panel/estilos/componentes.css';
import '@panel/estilos/pantallas.css';
import '@panel/estilos/graficos.css';
import '@panel/estilos/acceso.css';
import './equipo.css';
import { LISTAS } from './listas';
import { RUTAS_DEL_EQUIPO } from './rutas';

const almacen = crearAlmacenDeToken(sessionStorage);
const raiz = document.getElementById('raiz');

if (raiz !== null) {
  createRoot(raiz).render(
    <StrictMode>
      <Panel
        api={{ cliente: crearClienteDelEquipo(almacen), listas: LISTAS }}
        almacen={almacen}
        enrutador={createBrowserRouter(RUTAS_DEL_EQUIPO)}
      />
    </StrictMode>,
  );
}
