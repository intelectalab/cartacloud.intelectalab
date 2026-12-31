import '@fontsource/poppins/latin-500.css';
import '@fontsource/poppins/latin-600.css';
import '@fontsource/poppins/latin-700.css';
import '@fontsource-variable/inter/wght.css';
import './estilos/base.css';
import './estilos/componentes.css';
import './estilos/pantallas.css';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { Aplicacion } from './Aplicacion';
import { ProveedorDeAvisos } from './componentes/Avisos';
import { abrirBase } from './datos/base';
import { prepararSinRed } from './estado/aplicacion';
import { Tienda } from './estado/tienda';
import { PARAMETROS } from './parametros';
import { Pantallazo } from './pantallas/Pantallazo';
import { crearServidor } from './sincronizacion/api';

const contenedor = document.getElementById('raiz');
if (!contenedor) throw new Error('Falta el contenedor de la aplicación');
const raiz = createRoot(contenedor);

async function abrir(): Promise<void> {
  const base = await abrirBase();
  const tienda = new Tienda({ base, ahora: Date.now, parametros: PARAMETROS }, crearServidor());
  raiz.render(
    <StrictMode>
      <ProveedorDeAvisos>
        <Aplicacion tienda={tienda} />
      </ProveedorDeAvisos>
    </StrictMode>,
  );
}

const mostrar = (titulo: string, detalle: string) => {
  raiz.render(<Pantallazo titulo={titulo}>{detalle}</Pantallazo>);
};

prepararSinRed();
void navigator.locks.request('cartacloud-pos', { ifAvailable: true }, async (bloqueo) => {
  if (bloqueo === null) {
    mostrar(
      'El POS ya está abierto en otra pestaña',
      'Usa esa pestaña. Si no la encuentras, cierra el navegador y vuelve a entrar.',
    );
    return;
  }
  try {
    await abrir();
  } catch {
    mostrar(
      'No se pudieron abrir los datos de este equipo',
      'Reinicia el navegador. No borres sus datos: ahí están las ventas que faltan subir.',
    );
  }
  await new Promise(() => undefined);
});
