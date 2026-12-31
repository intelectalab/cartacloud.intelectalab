import type { Ajustes, Contenido, DatosDelSitio } from '@cartacloud/contenido-sitio';

export const VISTA_PREVIA = '/vista-previa';

export interface MensajeDeVista {
  tipo: 'cartacloud.vista';
  documento: 'ajustes' | 'pagina' | 'articulo';
  titulo: string;
  contenido: Ajustes | Contenido;
}

export const esMensajeDeVista = (dato: unknown): dato is MensajeDeVista =>
  typeof dato === 'object' && dato !== null && 'tipo' in dato && dato.tipo === 'cartacloud.vista';

export function conVista(
  datos: DatosDelSitio,
  { documento, titulo, contenido }: MensajeDeVista,
): { datos: DatosDelSitio; ruta: string } {
  if (documento === 'ajustes')
    return { datos: { ...datos, ajustes: contenido as Ajustes }, ruta: '/' };
  const publicacion = { ruta: VISTA_PREVIA, titulo, contenido: contenido as Contenido };
  return documento === 'pagina'
    ? { datos: { ...datos, paginas: [publicacion, ...datos.paginas] }, ruta: VISTA_PREVIA }
    : {
        datos: { ...datos, articulos: [publicacion, ...datos.articulos] },
        ruta: `/blog${VISTA_PREVIA}`,
      };
}
