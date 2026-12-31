import { ProveedorDeMarca } from '@panel/marca/contexto';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router';
import './estilos/letras.css';
import '@panel/estilos/base.css';
import './estilos/carta.css';
import { Rutas } from './Rutas';

const raiz = document.getElementById('raiz');
if (raiz !== null) {
  createRoot(raiz).render(
    <StrictMode>
      <ProveedorDeMarca>
        <BrowserRouter>
          <Rutas />
        </BrowserRouter>
      </ProveedorDeMarca>
    </StrictMode>,
  );
}
