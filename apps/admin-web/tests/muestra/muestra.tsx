import { createRoot } from 'react-dom/client';
import { createHashRouter } from 'react-router';
import '../../src/estilos/letras.css';
import '../../src/estilos/base.css';
import '../../src/estilos/estructura.css';
import '../../src/estilos/componentes.css';
import '../../src/estilos/pantallas.css';
import '../../src/estilos/graficos.css';
import '../../src/estilos/acceso.css';
import '../../src/estilos/personal.css';
import '../../src/estilos/eventos.css';
import { Panel } from '../../src/Panel';
import { RUTAS_DEL_PANEL } from '../../src/rutas';
import { apiDePrueba, TODAS_LAS_RUTAS } from '../ejemplos';

const raiz = document.getElementById('raiz');
if (raiz !== null) {
  const { cliente, almacen } = apiDePrueba();
  createRoot(raiz).render(
    <Panel
      api={{ cliente, listas: TODAS_LAS_RUTAS }}
      almacen={almacen}
      enrutador={createHashRouter(RUTAS_DEL_PANEL)}
    />,
  );
}
