import '@fontsource/poppins/latin-500.css';
import '@fontsource/poppins/latin-600.css';
import '@fontsource/poppins/latin-700.css';
import '@fontsource-variable/inter/wght.css';
import '../../src/estilos/base.css';
import '../../src/estilos/componentes.css';
import '../../src/estilos/pantallas.css';
import { createRoot } from 'react-dom/client';
import { Aplicacion } from '../../src/Aplicacion';
import { ProveedorDeAvisos } from '../../src/componentes/Avisos';
import { abrirBase } from '../../src/datos/base';
import { Tienda } from '../../src/estado/tienda';
import { PARAMETROS } from '../../src/parametros';
import { crearServidor } from '../../src/sincronizacion/api';
import { ServidorDePrueba } from '../apoyo/servidor';

const raiz = document.getElementById('raiz');
if (raiz !== null) {
  const servidor = new ServidorDePrueba();
  servidor.hora = Date.now;
  const base = await abrirBase(`muestra-${crypto.randomUUID()}`);
  const tienda = new Tienda(
    { base, ahora: Date.now, parametros: PARAMETROS },
    crearServidor(servidor.buscar),
  );
  createRoot(raiz).render(
    <ProveedorDeAvisos>
      <Aplicacion tienda={tienda} />
    </ProveedorDeAvisos>,
  );
}
