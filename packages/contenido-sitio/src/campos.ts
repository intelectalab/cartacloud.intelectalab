import type { Seccion, TipoDeSeccion } from './tipos.ts';

export interface Opcion {
  valor: string;
  nombre: string;
}

export type CampoDelSitio = { clave: string; etiqueta: string; ayuda?: string } & (
  | { tipo: 'texto' | 'parrafo' | 'escrito' | 'destino' | 'icono' | 'imagen' }
  | { tipo: 'numero' | 'soles' }
  | { tipo: 'interruptor' }
  | { tipo: 'lista'; opciones: readonly Opcion[] }
  | { tipo: 'lineas'; uno: string }
  | { tipo: 'grupo'; campos: readonly CampoDelSitio[] }
  | { tipo: 'elementos'; uno: string; campos: readonly CampoDelSitio[]; nombraCon: string }
);

export const ESCENAS: readonly Opcion[] = [
  { valor: 'ninguna', nombre: 'Sin demostración' },
  { valor: 'caja', nombre: 'Caja con el cable' },
  { valor: 'receta', nombre: 'Costo de un plato' },
  { valor: 'personal', nombre: 'Horario y costo' },
  { valor: 'salon', nombre: 'Plano de mesas' },
  { valor: 'comprobantes', nombre: 'Series por caja' },
  { valor: 'cadena', nombre: 'Comparar locales' },
  { valor: 'panel', nombre: 'Resumen del día' },
];

export const ICONOS: readonly Opcion[] = [
  { valor: 'aviso', nombre: 'Aviso' },
  { valor: 'balanza', nombre: 'Balanza' },
  { valor: 'basura', nombre: 'Basura' },
  { valor: 'caja', nombre: 'Caja' },
  { valor: 'calendario', nombre: 'Calendario' },
  { valor: 'camion', nombre: 'Camión' },
  { valor: 'candado', nombre: 'Candado' },
  { valor: 'capas', nombre: 'Capas' },
  { valor: 'cubiertos', nombre: 'Cubiertos' },
  { valor: 'dividir', nombre: 'Dividir' },
  { valor: 'documento', nombre: 'Documento' },
  { valor: 'edificio', nombre: 'Edificio' },
  { valor: 'enviar', nombre: 'Enviar' },
  { valor: 'etiqueta', nombre: 'Etiqueta' },
  { valor: 'fabrica', nombre: 'Fábrica' },
  { valor: 'grafico', nombre: 'Gráfico' },
  { valor: 'impresora', nombre: 'Impresora' },
  { valor: 'lista', nombre: 'Lista' },
  { valor: 'mapa', nombre: 'Mapa' },
  { valor: 'meta', nombre: 'Meta' },
  { valor: 'monedas', nombre: 'Monedas' },
  { valor: 'numeral', nombre: 'Numeral' },
  { valor: 'ojo', nombre: 'Ojo' },
  { valor: 'pantalla', nombre: 'Pantalla' },
  { valor: 'personas', nombre: 'Personas' },
  { valor: 'porcentaje', nombre: 'Porcentaje' },
  { valor: 'reloj', nombre: 'Reloj' },
  { valor: 'subir', nombre: 'Subir' },
  { valor: 'tablet', nombre: 'Tablet' },
  { valor: 'tienda', nombre: 'Tienda' },
  { valor: 'wifi', nombre: 'Conexión' },
];

const titulo: CampoDelSitio = { clave: 'titulo', etiqueta: 'Título', tipo: 'texto' };
const texto: CampoDelSitio = { clave: 'texto', etiqueta: 'Texto', tipo: 'parrafo' };
const icono: CampoDelSitio = { clave: 'icono', etiqueta: 'Ícono', tipo: 'icono' };
const estado: CampoDelSitio = {
  clave: 'estado',
  etiqueta: 'Disponibilidad',
  tipo: 'lista',
  ayuda: 'Lo que todavía no funciona se muestra como Próximamente.',
  opciones: [
    { valor: 'listo', nombre: 'Ya funciona' },
    { valor: 'pronto', nombre: 'Próximamente' },
  ],
};
const escena: CampoDelSitio = {
  clave: 'escena',
  etiqueta: 'Demostración',
  tipo: 'lista',
  opciones: ESCENAS,
};
const CAMPOS_DE_BOTON: readonly CampoDelSitio[] = [
  { clave: 'texto', etiqueta: 'Texto', tipo: 'texto' },
  { clave: 'destino', etiqueta: 'Lleva a', tipo: 'destino' },
];
const botones: CampoDelSitio = {
  clave: 'botones',
  etiqueta: 'Botones',
  tipo: 'elementos',
  uno: 'botón',
  nombraCon: 'texto',
  campos: CAMPOS_DE_BOTON,
};
const cuerpo: CampoDelSitio = {
  clave: 'cuerpo',
  etiqueta: 'Escrito',
  tipo: 'escrito',
  ayuda:
    'Deja una línea en blanco entre párrafos. Empieza con ## para un subtítulo, con - para una lista y con > para destacar una frase. Rodea con ** lo que va en negrita.',
};

const elementos = (
  uno: string,
  nombraCon: string,
  campos: readonly CampoDelSitio[],
): CampoDelSitio => ({
  clave: 'elementos',
  etiqueta: 'Contenido',
  tipo: 'elementos',
  uno,
  nombraCon,
  campos,
});

interface DefinicionDeSeccion {
  nombre: string;
  explica: string;
  campos: readonly CampoDelSitio[];
}

export const SECCIONES: Record<TipoDeSeccion, DefinicionDeSeccion> = {
  portada: {
    nombre: 'Portada',
    explica: 'El título grande con el que abre la página.',
    campos: [titulo, texto, escena, botones],
  },
  escena: {
    nombre: 'Demostración',
    explica: 'Un texto corto junto a una pantalla que se puede tocar.',
    campos: [
      titulo,
      texto,
      { clave: 'puntos', etiqueta: 'Puntos', tipo: 'lineas', uno: 'punto' },
      escena,
      {
        clave: 'lado',
        etiqueta: 'Lado de la demostración',
        tipo: 'lista',
        opciones: [
          { valor: 'derecha', nombre: 'Derecha' },
          { valor: 'izquierda', nombre: 'Izquierda' },
        ],
      },
      botones,
    ],
  },
  tarjetas: {
    nombre: 'Lista con íconos',
    explica: 'Funciones o ventajas, cada una con su ícono.',
    campos: [
      titulo,
      texto,
      elementos('elemento', 'titulo', [
        icono,
        titulo,
        texto,
        estado,
        { clave: 'destino', etiqueta: 'Lleva a', tipo: 'destino' },
      ]),
    ],
  },
  pasos: {
    nombre: 'Pasos',
    explica: 'Un proceso en orden.',
    campos: [titulo, texto, elementos('paso', 'titulo', [titulo, texto])],
  },
  comparacion: {
    nombre: 'Antes y ahora',
    explica: 'El problema de hoy junto a su solución.',
    campos: [
      titulo,
      elementos('comparación', 'antes', [
        { clave: 'antes', etiqueta: 'Hoy', tipo: 'parrafo' },
        { clave: 'ahora', etiqueta: 'Con CartaCloud', tipo: 'parrafo' },
      ]),
    ],
  },
  cifras: {
    nombre: 'Cifras',
    explica: 'Pocos números grandes. Usa solo datos reales.',
    campos: [
      titulo,
      elementos('cifra', 'cifra', [
        { clave: 'cifra', etiqueta: 'Cifra', tipo: 'texto' },
        { clave: 'texto', etiqueta: 'Qué significa', tipo: 'texto' },
      ]),
    ],
  },
  funciones: {
    nombre: 'Funciones',
    explica: 'La lista completa, con filtro de lo que ya funciona.',
    campos: [
      titulo,
      elementos('función', 'titulo', [
        { clave: 'grupo', etiqueta: 'Grupo', tipo: 'texto' },
        titulo,
        texto,
        estado,
      ]),
    ],
  },
  planes: {
    nombre: 'Planes y precios',
    explica: 'Muestra los planes que editas en Menú, contacto y planes.',
    campos: [titulo],
  },
  preguntas: {
    nombre: 'Preguntas',
    explica: 'Preguntas que se abren al tocarlas.',
    campos: [
      titulo,
      { clave: 'buscador', etiqueta: 'Con buscador', tipo: 'interruptor' },
      elementos('pregunta', 'pregunta', [
        { clave: 'grupo', etiqueta: 'Grupo', tipo: 'texto' },
        { clave: 'pregunta', etiqueta: 'Pregunta', tipo: 'texto' },
        { clave: 'respuesta', etiqueta: 'Respuesta', tipo: 'parrafo' },
      ]),
    ],
  },
  articulos: {
    nombre: 'Artículos del blog',
    explica: 'Los más nuevos aparecen primero.',
    campos: [
      titulo,
      {
        clave: 'cantidad',
        etiqueta: 'Cuántos mostrar',
        tipo: 'numero',
        ayuda: 'Escribe 0 para mostrarlos todos.',
      },
    ],
  },
  texto: { nombre: 'Escrito', explica: 'Párrafos, subtítulos y listas.', campos: [titulo, cuerpo] },
  imagen: {
    nombre: 'Imagen',
    explica: 'Una foto con su descripción.',
    campos: [
      { clave: 'imagen', etiqueta: 'Imagen', tipo: 'imagen' },
      {
        clave: 'descripcion',
        etiqueta: 'Qué se ve',
        tipo: 'texto',
        ayuda: 'Lo leen quienes no pueden ver la imagen.',
      },
      { clave: 'texto', etiqueta: 'Pie de foto', tipo: 'texto' },
    ],
  },
  llamado: {
    nombre: 'Invitación final',
    explica: 'Un cierre con botones.',
    campos: [titulo, texto, botones],
  },
  formulario: {
    nombre: 'Formulario de demo',
    explica: 'Guarda a cada interesado en este panel.',
    campos: [titulo, texto],
  },
};

const enlaces: CampoDelSitio = {
  clave: 'enlaces',
  etiqueta: 'Enlaces',
  tipo: 'elementos',
  uno: 'enlace',
  nombraCon: 'texto',
  campos: CAMPOS_DE_BOTON,
};

export const CAMPOS_DE_AJUSTES: readonly { titulo: string; campos: readonly CampoDelSitio[] }[] = [
  {
    titulo: 'Menú',
    campos: [
      {
        clave: 'menu',
        etiqueta: 'Opciones del menú',
        tipo: 'elementos',
        uno: 'opción',
        nombraCon: 'texto',
        campos: [
          ...CAMPOS_DE_BOTON,
          {
            clave: 'hijos',
            etiqueta: 'Submenú',
            tipo: 'elementos',
            uno: 'opción',
            nombraCon: 'texto',
            campos: [
              ...CAMPOS_DE_BOTON,
              { clave: 'detalle', etiqueta: 'Detalle', tipo: 'texto' },
              icono,
            ],
          },
        ],
      },
      {
        clave: 'botones',
        etiqueta: 'Botones del menú',
        tipo: 'grupo',
        campos: [
          { clave: 'ingresar', etiqueta: 'Entrar al sistema', tipo: 'texto' },
          { clave: 'demo', etiqueta: 'Pedir una demo', tipo: 'texto' },
        ],
      },
    ],
  },
  {
    titulo: 'Contacto y promoción',
    campos: [
      {
        clave: 'contacto',
        etiqueta: 'Contacto',
        tipo: 'grupo',
        campos: [
          {
            clave: 'whatsapp',
            etiqueta: 'WhatsApp',
            tipo: 'texto',
            ayuda: 'Con código de país, como 51987654321. Si lo dejas vacío, el botón no aparece.',
          },
          {
            clave: 'correo',
            etiqueta: 'Correo',
            tipo: 'texto',
            ayuda: 'Si lo dejas vacío, no aparece.',
          },
          { clave: 'ciudad', etiqueta: 'Ciudad', tipo: 'texto' },
        ],
      },
      {
        clave: 'aviso',
        etiqueta: 'Franja de promoción',
        tipo: 'grupo',
        ayuda: 'Aparece arriba de todo cuando las promociones están confirmadas.',
        campos: [
          { clave: 'texto', etiqueta: 'Texto', tipo: 'texto' },
          { clave: 'boton', etiqueta: 'Botón', tipo: 'texto' },
          { clave: 'destino', etiqueta: 'Lleva a', tipo: 'destino' },
        ],
      },
    ],
  },
  {
    titulo: 'Planes y precios',
    campos: [
      {
        clave: 'planes',
        etiqueta: 'Planes',
        tipo: 'elementos',
        uno: 'plan',
        nombraCon: 'nombre',
        campos: [
          { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto' },
          { clave: 'para', etiqueta: 'Para quién es', tipo: 'texto' },
          { clave: 'precio_cent', etiqueta: 'Precio al mes por local', tipo: 'soles' },
          { clave: 'destacado', etiqueta: 'Destacado', tipo: 'interruptor' },
          {
            clave: 'incluye',
            etiqueta: 'Incluye',
            tipo: 'elementos',
            uno: 'beneficio',
            nombraCon: 'texto',
            campos: [{ clave: 'texto', etiqueta: 'Beneficio', tipo: 'texto' }, estado],
          },
        ],
      },
      {
        clave: 'meses_de_regalo',
        etiqueta: 'Meses de regalo al pagar el año',
        tipo: 'numero',
        ayuda: 'Solo se muestra cuando las promociones están confirmadas.',
      },
    ],
  },
  {
    titulo: 'Pie de página',
    campos: [
      { clave: 'lema', etiqueta: 'Frase', tipo: 'texto' },
      {
        clave: 'pie',
        etiqueta: 'Columnas',
        tipo: 'elementos',
        uno: 'columna',
        nombraCon: 'titulo',
        campos: [titulo, enlaces],
      },
    ],
  },
  {
    titulo: 'Confirmaciones',
    campos: [
      {
        clave: 'confirmado',
        etiqueta: 'Ya está confirmado',
        tipo: 'grupo',
        ayuda: 'Mientras falte algo, los buscadores no muestran el sitio.',
        campos: [
          { clave: 'precios', etiqueta: 'Precios de los planes', tipo: 'interruptor' },
          { clave: 'promociones', etiqueta: 'Promociones', tipo: 'interruptor' },
          { clave: 'contacto', etiqueta: 'WhatsApp y correo', tipo: 'interruptor' },
          { clave: 'legales', etiqueta: 'Textos legales', tipo: 'interruptor' },
        ],
      },
    ],
  },
];

export const CAMPOS_DE_ARTICULO: readonly CampoDelSitio[] = [
  { clave: 'categoria', etiqueta: 'Categoría', tipo: 'texto' },
  { clave: 'minutos', etiqueta: 'Minutos de lectura', tipo: 'numero' },
  icono,
  {
    clave: 'imagen',
    etiqueta: 'Imagen de portada',
    tipo: 'imagen',
    ayuda: 'Si no subes una, se usa el ícono.',
  },
];

export function seccionNueva(tipo: TipoDeSeccion): Seccion {
  return { tipo, ...elementoNuevo(SECCIONES[tipo].campos) };
}

export function elementoNuevo(campos: readonly CampoDelSitio[]): Record<string, unknown> {
  return Object.fromEntries(
    campos.map((campo): [string, unknown] => {
      switch (campo.tipo) {
        case 'elementos':
        case 'lineas':
          return [campo.clave, []];
        case 'lista':
          return [campo.clave, campo.opciones[0]?.valor ?? ''];
        case 'grupo':
          return [campo.clave, elementoNuevo(campo.campos)];
        case 'interruptor':
          return [campo.clave, false];
        case 'numero':
        case 'soles':
          return [campo.clave, null];
        case 'texto':
        case 'parrafo':
        case 'escrito':
        case 'destino':
        case 'icono':
        case 'imagen':
          return [campo.clave, ''];
      }
    }),
  );
}
