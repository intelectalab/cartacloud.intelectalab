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
  { valor: 'nuevo', nombre: 'Nuevo', tono: 'acento' },
  { valor: 'contactado', nombre: 'Contactado', tono: 'atencion' },
  { valor: 'demo', nombre: 'Con demo', tono: 'atencion' },
  { valor: 'cliente', nombre: 'Cliente', tono: 'bien' },
  { valor: 'perdido', nombre: 'Perdido', tono: 'mal' },
] as const;

export const MOTIVOS = [
  { valor: 'precio', nombre: 'Le pareció caro' },
  { valor: 'falta_funcion', nombre: 'Le falta una función' },
  { valor: 'se_quedo_con_su_sistema', nombre: 'Se quedó con su sistema' },
  { valor: 'no_contesto', nombre: 'No contestó' },
  { valor: 'cerro_local', nombre: 'Cerró su local' },
  { valor: 'otro', nombre: 'Otro motivo' },
];

const LOCALES: Record<string, string> = {
  '1': 'Un local',
  '2-4': 'De 2 a 4 locales',
  '5+': '5 locales o más',
  aun_no: 'Aún no abre',
};

export const nombreDeLocales = (valor: string | null) =>
  valor === null ? null : (LOCALES[valor] ?? valor);

export const nombreDeEtapa = (estado: string) =>
  ETAPAS.find(({ valor }) => valor === estado)?.nombre ?? estado;

const CIFRAS_DE_UN_CELULAR = 9;
export const paraWhatsapp = (telefono: string) => {
  const cifras = telefono.replace(/\D/g, '');
  return `https://wa.me/${cifras.length === CIFRAS_DE_UN_CELULAR ? '51' : ''}${cifras}`;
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
