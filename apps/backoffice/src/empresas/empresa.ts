import type { DefinicionDeCampo } from '@panel/formulario/campos';

export interface Empresa {
  id: number;
  ruc: string;
  razon_social: string;
  nombre_comercial: string | null;
  plan: string;
  estado_suscripcion: string;
  mensualidad_cent: number | null;
  firmada_en: string | null;
  creado_en: string;
  locales: number;
  ultimo_dia: string | null;
}

export interface Ficha extends Empresa {
  locales_detalle: {
    id: number;
    nombre: string;
    direccion: string;
    activo: boolean;
    ultimo_dia: string | null;
  }[];
  administrador: { nombre: string; correo: string | null; ya_entro: boolean } | null;
  cambios: {
    id: number;
    plan: string;
    estado: string;
    mensualidad_cent: number | null;
    motivo: string;
    hecho_por: string;
    creado_en: string;
  }[];
  ia: { costo_mc: number; tope_mc: number; respuestas: number };
  permite_guardar: boolean;
}

export const PLANES = [
  { valor: 'mostrador', nombre: 'Mostrador' },
  { valor: 'local', nombre: 'Local' },
  { valor: 'cadena', nombre: 'Cadena' },
];

export const ESTADOS = [
  { valor: 'prueba', nombre: 'En prueba', tono: 'acento' },
  { valor: 'activa', nombre: 'Activa', tono: 'bien' },
  { valor: 'en_gracia', nombre: 'En gracia', tono: 'atencion' },
  { valor: 'solo_lectura', nombre: 'Solo lectura', tono: 'mal' },
  { valor: 'suspendida', nombre: 'Suspendida', tono: 'mal' },
  { valor: 'baja', nombre: 'De baja', tono: 'mal' },
];

const nombrar = (opciones: { valor: string; nombre: string }[]) => (buscado: string) =>
  opciones.find(({ valor }) => valor === buscado)?.nombre ?? buscado;

export const nombreDePlan = nombrar(PLANES);
export const nombreDeEstado = nombrar(ESTADOS);
export const tonoDeEstado = (estado: string) =>
  ESTADOS.find(({ valor }) => valor === estado)?.tono ?? 'acento';

export const nombreDe = ({ nombre_comercial: comercial, razon_social: razon }: Empresa) =>
  comercial ?? razon;

const PLAN: DefinicionDeCampo = {
  clave: 'plan',
  etiqueta: 'Plan',
  tipo: 'lista',
  opciones: PLANES,
  obligatorio: true,
  mitad: true,
};

const MENSUALIDAD: DefinicionDeCampo = {
  clave: 'mensualidad_cent',
  etiqueta: 'Mensualidad acordada',
  tipo: 'decimal',
  decimales: 2,
  unidad: 'soles',
  maximo: 100000000,
  ayuda: 'Lo que paga al mes, sin IGV. Si lo dejas vacío, no suma en los números del mes.',
};

export const CAMPOS_DE_ALTA: readonly DefinicionDeCampo[] = [
  {
    clave: 'ruc',
    etiqueta: 'RUC',
    tipo: 'texto',
    obligatorio: true,
    maximo: 11,
    patron: { regla: /^[12]\d{10}$/, mensaje: 'Escribe las 11 cifras del RUC.' },
    ayuda: 'CartaCloud todavía no atiende a empresas del Nuevo RUS.',
  },
  {
    clave: 'razon_social',
    etiqueta: 'Razón social',
    tipo: 'texto',
    obligatorio: true,
    maximo: 200,
  },
  PLAN,
  {
    clave: 'estado_suscripcion',
    etiqueta: 'Empieza',
    tipo: 'lista',
    opciones: ESTADOS.slice(0, 2),
    obligatorio: true,
    mitad: true,
  },
  { ...MENSUALIDAD, mitad: true },
  { clave: 'firmada_en', etiqueta: 'Fecha de firma', tipo: 'fecha', mitad: true },
  {
    clave: 'nombre',
    etiqueta: 'Nombre del administrador',
    tipo: 'texto',
    obligatorio: true,
    maximo: 120,
  },
  {
    clave: 'correo',
    etiqueta: 'Correo del administrador',
    tipo: 'texto',
    obligatorio: true,
    maximo: 254,
  },
];

export const CAMPOS_DE_SUSCRIPCION: readonly DefinicionDeCampo[] = [
  PLAN,
  {
    clave: 'estado_suscripcion',
    etiqueta: 'Estado',
    tipo: 'lista',
    opciones: ESTADOS,
    obligatorio: true,
    mitad: true,
    ayuda:
      'En solo lectura, suspendida y de baja, el restaurante consulta y descarga sus datos, pero no guarda ni emite.',
  },
  MENSUALIDAD,
  { clave: 'motivo', etiqueta: 'Motivo', tipo: 'texto', obligatorio: true, maximo: 200 },
];
