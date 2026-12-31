import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import type { Ajustes, DatosDelSitio, Publicacion } from '@cartacloud/contenido-sitio';
import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { Sitio } from '../src/Sitio';

type Documento = Publicacion & { tipo: string };

const documentos = JSON.parse(
  readFileSync(resolve('apps/api/database/sitio/contenido-inicial.json'), 'utf8'),
) as Documento[];
const deTipo = (tipo: string) => documentos.filter((documento) => documento.tipo === tipo);

export const DATOS: DatosDelSitio = {
  ajustes: deTipo('ajustes')[0]?.contenido as Ajustes,
  paginas: deTipo('pagina'),
  articulos: deTipo('articulo'),
};

export const conAjustes = (ajustes: Ajustes): DatosDelSitio => ({
  ...DATOS,
  ajustes: { ...DATOS.ajustes, ...ajustes },
});

export const abrir = (ruta: string, datos: DatosDelSitio = DATOS) =>
  render(
    <MemoryRouter initialEntries={[ruta]}>
      <Sitio carga={datos} />
    </MemoryRouter>,
  );
