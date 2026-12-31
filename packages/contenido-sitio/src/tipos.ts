export type Texto = string | null | undefined;
export type EstadoDeFuncion = 'listo' | 'pronto';

export interface Boton {
  texto?: Texto;
  destino?: Texto;
}

export interface Elemento extends Boton {
  icono?: Texto;
  titulo?: Texto;
  estado?: Texto;
  grupo?: Texto;
  antes?: Texto;
  ahora?: Texto;
  cifra?: Texto;
  pregunta?: Texto;
  respuesta?: Texto;
}

export type TipoDeSeccion =
  | 'portada'
  | 'escena'
  | 'tarjetas'
  | 'pasos'
  | 'comparacion'
  | 'funciones'
  | 'planes'
  | 'preguntas'
  | 'articulos'
  | 'llamado'
  | 'formulario'
  | 'texto'
  | 'imagen'
  | 'cifras';

export interface Seccion {
  tipo: TipoDeSeccion;
  titulo?: Texto;
  texto?: Texto;
  cuerpo?: Texto;
  escena?: Texto;
  lado?: Texto;
  imagen?: Texto;
  descripcion?: Texto;
  cantidad?: number | null;
  buscador?: boolean | null;
  puntos?: Texto[] | null;
  botones?: Boton[] | null;
  elementos?: Elemento[] | null;
}

export interface Contenido {
  descripcion?: Texto;
  categoria?: Texto;
  icono?: Texto;
  minutos?: number | null;
  imagen?: Texto;
  secciones?: Seccion[] | null;
}

export interface Publicacion {
  ruta: string;
  titulo: string;
  publicado_en?: string;
  contenido: Contenido;
}

export interface OpcionDeMenu extends Boton {
  hijos?: (Boton & { detalle?: Texto; icono?: Texto })[] | null;
}

export interface Plan {
  nombre?: Texto;
  para?: Texto;
  precio_cent?: number | null;
  destacado?: boolean | null;
  incluye?: { texto?: Texto; estado?: Texto }[] | null;
}

export interface Ajustes {
  lema?: Texto;
  contacto?: { whatsapp?: Texto; correo?: Texto; ciudad?: Texto } | null;
  aviso?: { texto?: Texto; boton?: Texto; destino?: Texto } | null;
  botones?: { ingresar?: Texto; demo?: Texto } | null;
  menu?: OpcionDeMenu[] | null;
  pie?: { titulo?: Texto; enlaces?: Boton[] | null }[] | null;
  planes?: Plan[] | null;
  meses_de_regalo?: number | null;
  confirmado?: {
    precios?: boolean | null;
    promociones?: boolean | null;
    contacto?: boolean | null;
    legales?: boolean | null;
  } | null;
}

export interface DatosDelSitio {
  ajustes: Ajustes | null;
  paginas: Publicacion[];
  articulos: Publicacion[];
}

export const SIN_CONFIRMAR = {
  precios: 'los precios de los planes',
  promociones: 'las promociones',
  contacto: 'el WhatsApp y el correo de ventas',
  legales: 'los textos legales',
} as const;

export function faltaConfirmar(ajustes: Ajustes | null): string[] {
  return Object.entries(SIN_CONFIRMAR)
    .filter(([clave]) => ajustes?.confirmado?.[clave as keyof typeof SIN_CONFIRMAR] !== true)
    .map(([, nombre]) => nombre);
}
