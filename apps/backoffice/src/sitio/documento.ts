import type { Registro } from '@panel/formulario/campos';

export interface Resumen {
  id: number;
  tipo: 'ajustes' | 'pagina' | 'articulo';
  ruta: string;
  titulo: string;
  estado: 'borrador' | 'publicado' | 'con_cambios' | 'archivado';
  publicado_en: string | null;
  cambiado_en: string;
}

export interface Documento extends Resumen {
  contenido: Registro;
  historial: {
    id: number;
    accion: string;
    motivo: string | null;
    quien: string | null;
    creado_en: string;
  }[];
}

export const ESTADOS = {
  publicado: { nombre: 'Publicado', tono: 'bien' },
  con_cambios: { nombre: 'Con cambios sin publicar', tono: 'atencion' },
  borrador: { nombre: 'Borrador', tono: 'acento' },
  archivado: { nombre: 'Archivado', tono: 'mal' },
} as const;

const ACCIONES: Record<string, string> = {
  crear: 'Creado',
  guardar: 'Borrador guardado',
  publicar: 'Publicado',
  retirar: 'Retirado del sitio',
  archivar: 'Archivado',
  recuperar: 'Recuperado',
};

export const nombreDeAccion = (accion: string) => ACCIONES[accion] ?? accion;

export const direccionPublica = ({ tipo, ruta }: Pick<Resumen, 'tipo' | 'ruta'>) =>
  tipo === 'articulo' ? `/blog${ruta}` : tipo === 'ajustes' ? '/' : ruta;

export const comoRuta = (titulo: string) =>
  `/${titulo
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')}`;

export const SITIO =
  (import.meta.env['VITE_SITIO_URL'] as string | undefined) ?? 'http://localhost:5193';
