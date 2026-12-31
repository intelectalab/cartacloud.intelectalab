import type { DatosDelSitio } from '@cartacloud/contenido-sitio';
import { StrictMode } from 'react';
import { renderToString } from 'react-dom/server';
import { StaticRouter } from 'react-router';
import { publicacionDe, Sitio, tituloDe } from './Sitio';

export { faltaConfirmar } from '@cartacloud/contenido-sitio';

export function dibujar(datos: DatosDelSitio, ruta: string) {
  const publicacion = publicacionDe(datos, ruta);
  return {
    titulo: tituloDe(ruta, publicacion?.titulo ?? 'Página no encontrada'),
    descripcion: publicacion?.contenido.descripcion ?? '',
    cuerpo: renderToString(
      <StrictMode>
        <StaticRouter location={ruta}>
          <Sitio carga={datos} />
        </StaticRouter>
      </StrictMode>,
    ),
  };
}
