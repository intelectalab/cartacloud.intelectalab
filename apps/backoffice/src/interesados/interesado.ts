import type { DefinicionDeCampo, Borrador } from '@panel/formulario/campos';

export interface Interesado {
  id: number;
  nombre: string;
  telefono: string;
  correo: string | null;
  local_nombre: string | null;
  locales: string | null;
  tipo_negocio: string | null;
  sistema_actual: string | null;
  plan_interes: string | null;
  mensaje: string | null;
  origen: string;
  pagina_origen: string | null;
  consentimiento_marketing: boolean;
  estado: string;
  motivo_perdida: string | null;
  proximo_contacto: string | null;
  creado_en: string;
}

export interface Ficha extends Interesado {
  notas: {
    id: number;
    autor: string;
    texto: string;
    estado_nuevo: string | null;
    creado_en: string;
  }[];
}

export const ETAPAS = [
  { valor: 'nuevo', nombre: 'Nuevo', tono: 'acento', ayuda: 'Escríbeles el mismo día.' },
  {
    valor: 'contactado',
    nombre: 'Contactado',
    tono: 'atencion',
    ayuda: 'Acuerda la visita o la demo.',
  },
  {
    valor: 'demo',
    nombre: 'Con demo',
    tono: 'atencion',
    ayuda: 'Antes de la demo, carga de 10 a 15 platos de su carta.',
  },
  { valor: 'cliente', nombre: 'Cliente', tono: 'bien', ayuda: 'Ya firmó e hizo su primer pago.' },
  {
    valor: 'perdido',
    nombre: 'Perdido',
    tono: 'mal',
    ayuda: 'Siempre con su motivo: así sabemos qué mejorar.',
  },
] as const;

export const MOTIVOS = [
  { valor: 'precio', nombre: 'Le pareció caro' },
  { valor: 'falta_funcion', nombre: 'Le falta una función' },
  { valor: 'se_quedo_con_su_sistema', nombre: 'Se quedó con su sistema' },
  { valor: 'no_contesto', nombre: 'No contestó' },
  { valor: 'cerro_local', nombre: 'Cerró su local' },
  { valor: 'otro', nombre: 'Otro motivo' },
];

export const LOCALES = [
  { valor: '1', nombre: 'Un local' },
  { valor: '2-4', nombre: 'De 2 a 4 locales' },
  { valor: '5+', nombre: '5 locales o más' },
  { valor: 'aun_no', nombre: 'Aún no abre' },
];

export const nombreDeLocales = (buscado: string | null) =>
  LOCALES.find(({ valor }) => valor === buscado)?.nombre ?? buscado;

export const tocaContactar = (
  { estado, proximo_contacto: proximo }: Interesado,
  hoy: string,
): boolean => proximo !== null && proximo <= hoy && estado !== 'cliente' && estado !== 'perdido';

export const nombreDeEtapa = (estado: string) =>
  ETAPAS.find(({ valor }) => valor === estado)?.nombre ?? estado;

const CIFRAS_DE_UN_CELULAR = 9;
export const paraWhatsapp = ({ telefono, nombre }: Interesado) => {
  const cifras = telefono.replace(/\D/g, '');
  const saludo = `Hola, ${nombre.split(' ')[0] ?? nombre}. Te escribo de CartaCloud por la demo que pediste.`;
  return `https://wa.me/${cifras.length === CIFRAS_DE_UN_CELULAR ? '51' : ''}${cifras}?text=${encodeURIComponent(saludo)}`;
};

export const camposDeSeguimiento = (borrador: Borrador): readonly DefinicionDeCampo[] => [
  { clave: 'estado', etiqueta: 'Etapa', tipo: 'lista', opciones: ETAPAS, obligatorio: true },
  ...(borrador['estado'] === 'perdido'
    ? [
        {
          clave: 'motivo_perdida',
          etiqueta: 'Por qué se perdió',
          tipo: 'lista' as const,
          opciones: MOTIVOS,
          obligatorio: true,
        },
      ]
    : []),
  { clave: 'proximo_contacto', etiqueta: 'Próximo contacto', tipo: 'fecha' },
  { clave: 'nota', etiqueta: 'Nota', tipo: 'parrafo', maximo: 2000 },
];
