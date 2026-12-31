import {
  Archive,
  ArrowUpDown,
  BadgeCheck,
  BookOpen,
  Boxes,
  CalendarRange,
  ChartSpline,
  CircleHelp,
  CircleSlash,
  ClipboardCheck,
  Copy,
  Eye,
  HandHeart,
  History,
  Info,
  KeyRound,
  ListChecks,
  ListFilter,
  Lock,
  MessageCircle,
  MousePointerClick,
  Moon,
  Palette,
  Pencil,
  Percent,
  Plus,
  ReceiptText,
  RotateCcw,
  Save,
  Scale,
  Search,
  Send,
  Settings,
  ShieldCheck,
  Smartphone,
  Store,
  Tag,
  Target,
  Timer,
  ToggleRight,
  TriangleAlert,
  UserPlus,
  UserX,
  type LucideIcon,
} from 'lucide-react';
import type { IdDePantalla } from '../estructura/pantallas';
import type { Trato } from '../marca/marca';
import { conVocabulario } from '../marca/vocabulario';
import { contiene } from '../util/texto';

interface Linea {
  icono: LucideIcon;
  texto: string;
}

export interface Regla extends Linea {
  destino?: string;
}

export interface GuiaDePantalla {
  proposito: string;
  tareas: readonly { titulo: string; pasos: readonly Linea[] }[];
  reglas: readonly Regla[];
}

const paso = (icono: LucideIcon, texto: string): Linea => ({ icono, texto });
const regla = (icono: LucideIcon, texto: string, destino?: string): Regla => ({
  icono,
  texto,
  ...(destino === undefined ? {} : { destino }),
});

const METAS = '/configuracion/metas';
const LOCALES = '/configuracion/locales';
const ROLES = '/configuracion/roles';

export const GUIAS: Record<IdDePantalla, GuiaDePantalla> = {
  resumen: {
    proposito: 'Cómo va tu negocio, en un minuto.',
    tareas: [
      {
        titulo: 'Revisar el día',
        pasos: [
          paso(Store, 'Elige un local'),
          paso(CalendarRange, 'Elige las fechas'),
          paso(TriangleAlert, 'Mira tus alertas'),
          paso(MousePointerClick, 'Toca una cifra para ver más'),
        ],
      },
    ],
    reglas: [
      regla(Timer, 'Hora en que termina el día', LOCALES),
      regla(Target, 'Metas de insumos y personal', METAS),
    ],
  },
  ventas: {
    proposito: 'Cuánto vendiste, cuándo, qué platos y quién los vendió.',
    tareas: [
      {
        titulo: 'Encontrar tus días flojos',
        pasos: [
          paso(CalendarRange, 'Elige 7 días o Mes'),
          paso(ChartSpline, 'Abre Días y horas'),
          paso(MousePointerClick, 'Recorre el gráfico'),
        ],
      },
    ],
    reglas: [
      regla(Percent, 'Recargo al consumo', '/configuracion/recargo'),
      regla(Info, 'La venta neta no incluye IGV ni propinas'),
    ],
  },
  caja: {
    proposito: 'Tus cajas, comprobantes y cierres de turno.',
    tareas: [
      {
        titulo: 'Atender un comprobante rechazado',
        pasos: [
          paso(ReceiptText, 'Abre Comprobantes'),
          paso(ListFilter, 'Filtra por Rechazado'),
          paso(Eye, 'Ábrelo y revisa sus datos'),
          paso(BadgeCheck, 'Sigue vendiendo: la caja no se detiene'),
        ],
      },
      {
        titulo: 'Revisar un cierre de caja',
        pasos: [
          paso(CalendarRange, 'Elige los días arriba'),
          paso(Scale, 'Abre Arqueos'),
          paso(Eye, 'Abre el turno para ver cada conteo'),
        ],
      },
    ],
    reglas: [
      regla(Settings, 'Tus cajas', '/configuracion/cajas'),
      regla(Scale, 'Tasas de impuesto', '/configuracion/impuestos'),
      regla(Lock, 'El número de un comprobante anulado no se reutiliza'),
    ],
  },
  anulaciones: {
    proposito: 'Qué se anula, cuánto y por qué.',
    tareas: [
      {
        titulo: 'Revisar una diferencia',
        pasos: [
          paso(Store, 'Elige un local'),
          paso(ArrowUpDown, 'Ordena por diferencia'),
          paso(Eye, 'Mira Después de enviar'),
          paso(MessageCircle, 'Conversa antes de concluir'),
        ],
      },
    ],
    reglas: [
      regla(ShieldCheck, 'Quién puede autorizar', ROLES),
      regla(Lock, 'Lo enviado a cocina siempre pide autorización'),
    ],
  },
  carta: {
    proposito: 'Tus platos, sus precios y cuánto dejan.',
    tareas: [
      {
        titulo: 'Agregar un plato',
        pasos: [
          paso(BookOpen, 'Abre Platos'),
          paso(Plus, 'Toca Nuevo plato'),
          paso(Save, 'Completa y guarda'),
          paso(Tag, 'Ponle su precio'),
        ],
      },
      {
        titulo: 'Cambiar un precio',
        pasos: [
          paso(MousePointerClick, 'Abre el plato'),
          paso(Plus, 'Toca Nuevo precio'),
          paso(CalendarRange, 'Elige si empieza ahora o después'),
        ],
      },
      {
        titulo: 'Preguntar término o extras',
        pasos: [
          paso(ListChecks, 'Abre Opciones y crea un grupo'),
          paso(MousePointerClick, 'Abre el plato'),
          paso(Pencil, 'Toca Elegir grupos'),
        ],
      },
      {
        titulo: 'Avisar que algo se acabó',
        pasos: [
          paso(CircleSlash, 'Abre Agotados'),
          paso(Plus, 'Toca Marcar agotado'),
          paso(RotateCcw, 'Cuando haya otra vez, vuelve a venderlo'),
        ],
      },
      {
        titulo: 'Decidir qué hacer con un plato',
        pasos: [
          paso(Store, 'Elige un local'),
          paso(MousePointerClick, 'Toca un punto del gráfico'),
          paso(BookOpen, 'Lee la recomendación'),
        ],
      },
      {
        titulo: 'Escribir la receta de un plato',
        pasos: [
          paso(MousePointerClick, 'Abre el plato'),
          paso(Eye, 'Toca Ver la receta'),
          paso(Pencil, 'Escribe sus insumos y cantidades'),
          paso(Percent, 'Mira cuánto queda en Margen de cada plato'),
        ],
      },
    ],
    reglas: [
      regla(History, 'Un precio o una receta nueva no cambia tus ventas pasadas'),
      regla(Archive, 'Archivar un plato conserva sus ventas'),
      regla(Target, 'Desde cuándo un plato es popular', METAS),
    ],
  },
  insumos: {
    proposito: 'Qué tienes, qué falta y qué se pierde.',
    tareas: [
      {
        titulo: 'Agregar un insumo',
        pasos: [
          paso(Plus, 'Toca Nuevo insumo'),
          paso(Boxes, 'Indica cómo lo compras y cómo lo usas'),
          paso(ToggleRight, 'Elige cómo se descuenta'),
          paso(Save, 'Guarda'),
        ],
      },
      {
        titulo: 'Registrar una compra',
        pasos: [
          paso(Store, 'Elige un local y abre Compras'),
          paso(Plus, 'Toca Registrar compra'),
          paso(ReceiptText, 'Copia los precios del comprobante'),
          paso(Save, 'Guarda: el stock sube'),
        ],
      },
      {
        titulo: 'Contar el stock',
        pasos: [
          paso(Store, 'Elige un local y abre Conteo'),
          paso(ClipboardCheck, 'Toca Empezar conteo'),
          paso(Pencil, 'Escribe lo que ves'),
          paso(Scale, 'Explica cada diferencia y cierra'),
        ],
      },
      {
        titulo: 'Registrar algo que se perdió',
        pasos: [
          paso(Store, 'Elige un local y abre Mermas'),
          paso(Plus, 'Toca Registrar merma'),
          paso(TriangleAlert, 'Di qué pasó'),
        ],
      },
    ],
    reglas: [
      regla(Target, 'Aviso por alza de precio', METAS),
      regla(ClipboardCheck, 'Los insumos por conteo solo cambian con un inventario'),
      regla(History, 'Una compra guardada no se cambia'),
    ],
  },
  personal: {
    proposito: 'Cuánto cuesta tu equipo y cómo se reparte.',
    tareas: [
      {
        titulo: 'Revisar la semana',
        pasos: [
          paso(CalendarRange, 'Elige 7 días'),
          paso(Target, 'Compara el costo con tu meta'),
          paso(Eye, 'Abre Equipo para ver las horas'),
        ],
      },
      {
        titulo: 'Programar turnos',
        pasos: [
          paso(Pencil, 'Escribe el costo por hora en Equipo'),
          paso(Store, 'Elige el local y abre Turnos'),
          paso(Plus, 'Agrega el horario en el día'),
        ],
      },
      {
        titulo: 'Corregir una marca',
        pasos: [
          paso(ListFilter, 'Filtra Marcas por corregir'),
          paso(Plus, 'Agrega la entrada o salida que falta'),
          paso(Save, 'Escribe el motivo y guarda'),
        ],
      },
      {
        titulo: 'Repartir propinas o recargo',
        pasos: [
          paso(Store, 'Elige el local y abre Reparto'),
          paso(CalendarRange, 'Elige días que ya terminaron'),
          paso(Eye, 'Calcula y revisa cuánto le toca a cada uno'),
          paso(Lock, 'Cierra: después no se cambia'),
        ],
      },
    ],
    reglas: [
      regla(Target, 'Meta de costo laboral', METAS),
      regla(HandHeart, 'El recargo se reparte entre todo el personal'),
    ],
  },
  eventos: {
    proposito: 'Tus cotizaciones y lo que deja cada evento.',
    tareas: [
      {
        titulo: 'Preparar una cotización',
        pasos: [
          paso(Plus, 'Elige el local y toca Nueva cotización'),
          paso(BookOpen, 'Agrega platos y cargos'),
          paso(Send, 'Imprímela y márcala como enviada'),
        ],
      },
      {
        titulo: 'Cuando {el cliente} acepta',
        pasos: [
          paso(BadgeCheck, 'Toca Confirmar evento'),
          paso(HandHeart, 'Registra su adelanto'),
          paso(Lock, 'El ambiente y la fecha quedan separados'),
        ],
      },
      {
        titulo: 'Después del evento',
        pasos: [
          paso(ClipboardCheck, 'Toca Cerrar evento'),
          paso(ReceiptText, 'Escribe cuánto costó de verdad'),
          paso(Scale, 'Compara con lo previsto'),
        ],
      },
    ],
    reglas: [
      regla(Pencil, 'Solo un borrador cambia sus platos y precios'),
      regla(Settings, 'Código y pie de las cotizaciones', '/personalizacion/documentos'),
      regla(BookOpen, 'El costo sale de tus recetas vigentes'),
    ],
  },
  clientes: {
    proposito: 'A quién atiendes y qué permisos te dio.',
    tareas: [
      {
        titulo: 'Registrar {un cliente}',
        pasos: [
          paso(Plus, 'Toca Nuevo cliente'),
          paso(Pencil, 'Completa sus datos'),
          paso(Save, 'Guarda'),
          paso(ShieldCheck, 'Registra los permisos que te dé'),
        ],
      },
      {
        titulo: 'Si pide ver o eliminar sus datos',
        pasos: [
          paso(Search, 'Busca su nombre y ábrelo'),
          paso(Eye, 'Descarga sus datos y entrégaselos'),
          paso(UserX, 'O toca Eliminar datos'),
        ],
      },
    ],
    reglas: [
      regla(HandHeart, 'Sin permiso de promociones, no le escribas'),
      regla(ReceiptText, 'Sus ventas y comprobantes se conservan'),
      regla(ShieldCheck, 'Quién descarga o elimina datos', ROLES),
    ],
  },
  red: {
    proposito: 'Tus locales, uno al lado del otro.',
    tareas: [
      {
        titulo: 'Comparar locales',
        pasos: [
          paso(CalendarRange, 'Elige 7 días o más'),
          paso(Store, 'Abre Comparativo'),
          paso(ArrowUpDown, 'Ordena por lo que te interese'),
        ],
      },
    ],
    reglas: [regla(Store, 'Tus locales', LOCALES), regla(Target, 'Metas de cada local', METAS)],
  },
  impacto: {
    proposito: 'Qué mejoró desde que usas el sistema.',
    tareas: [
      {
        titulo: 'Leer un indicador',
        pasos: [
          paso(Store, 'Elige un local o toda la red'),
          paso(ArrowUpDown, 'Compara antes y ahora'),
          paso(Info, 'Toca el icono para saber qué mide'),
        ],
      },
    ],
    reglas: [regla(Info, 'Los errores suben al inicio: antes nadie los contaba')],
  },
  configuracion: {
    proposito: 'Cómo funciona tu empresa y cada local.',
    tareas: [
      {
        titulo: 'Preparar un local',
        pasos: [
          paso(Store, 'Crea el local en Locales'),
          paso(ReceiptText, 'Crea su caja en Cajas'),
          paso(ListChecks, 'Crea sus ambientes y mesas en Salón y mesas'),
        ],
      },
      {
        titulo: 'Elegir el régimen de impuestos',
        pasos: [
          paso(MessageCircle, 'Confirma con tu contador cuál te toca'),
          paso(Scale, 'Entra a Impuestos y toca Registrar régimen'),
          paso(CalendarRange, 'Elige desde qué fecha rige'),
        ],
      },
      {
        titulo: 'Activar el equipo de una caja',
        pasos: [
          paso(Smartphone, 'Abre la caja en Equipos de caja'),
          paso(KeyRound, 'Crea su código: dura 15 minutos'),
          paso(Pencil, 'Escríbelo en el equipo'),
        ],
      },
      {
        titulo: 'Si un equipo se pierde o se daña',
        pasos: [
          paso(Smartphone, 'Abre su caja en Equipos de caja'),
          paso(Lock, 'Toca Revocar equipo y escribe el motivo'),
          paso(KeyRound, 'Activa otro: tendrá series nuevas'),
        ],
      },
      {
        titulo: 'Vigilar los precios de compra',
        pasos: [
          paso(Percent, 'Elige el porcentaje en Aviso de precios'),
          paso(Save, 'Guarda los cambios'),
        ],
      },
      {
        titulo: 'Dar acceso a una persona',
        pasos: [
          paso(UserPlus, 'Créala en Personas'),
          paso(KeyRound, 'Asígnale un rol y un local'),
          paso(Copy, 'Crea su enlace y cópialo'),
          paso(Send, 'Envíaselo: dura 48 horas'),
        ],
      },
      {
        titulo: 'Crear un rol a tu medida',
        pasos: [
          paso(Copy, 'Copia el rol más parecido'),
          paso(ToggleRight, 'Enciende o apaga permisos'),
          paso(Percent, 'Ajusta sus topes'),
        ],
      },
      {
        titulo: 'Decidir quién usa PIN',
        pasos: [
          paso(KeyRound, 'Crea su PIN en su ficha'),
          paso(ToggleRight, 'Decide en el rol si lo pide'),
          paso(UserPlus, 'Haz una excepción en su ficha'),
        ],
      },
      {
        titulo: 'Cuando alguien deja la empresa',
        pasos: [
          paso(Eye, 'Abre su ficha en Personas'),
          paso(UserX, 'Toca Desactivar'),
          paso(History, 'Su historial se conserva'),
        ],
      },
    ],
    reglas: [
      regla(Lock, 'Solo ves lo que tu rol permite'),
      regla(History, 'Quién cambió qué', '/configuracion/historial'),
    ],
  },
  personalizacion: {
    proposito: 'Cómo se ve tu marca y qué dicen tus mensajes.',
    tareas: [
      {
        titulo: 'Cambiar tus colores',
        pasos: [
          paso(Palette, 'Elige tus tres colores'),
          paso(BadgeCheck, 'Usa la versión corregida si se lee mal'),
          paso(Moon, 'Revisa en claro y en oscuro'),
          paso(Save, 'Guarda'),
        ],
      },
    ],
    reglas: [
      regla(Lock, 'Los colores de alerta no cambian'),
      regla(ReceiptText, 'Las series de comprobantes no se cambian'),
    ],
  },
  autoayuda: {
    proposito: 'Todas las guías en un solo lugar.',
    tareas: [
      {
        titulo: 'Encontrar una guía',
        pasos: [
          paso(Search, 'Escribe lo que buscas'),
          paso(CircleHelp, 'Abre la guía'),
          paso(MousePointerClick, 'Ve directo a la pantalla'),
        ],
      },
    ],
    reglas: [regla(ToggleRight, 'Encender o apagar la ayuda', '/configuracion/ayuda')],
  },
  cuenta: {
    proposito: 'Tus datos y la seguridad de tu acceso.',
    tareas: [
      {
        titulo: 'Activar la verificación en dos pasos',
        pasos: [
          paso(Smartphone, 'Instala una app de códigos en tu celular'),
          paso(ShieldCheck, 'Toca Activar y escanea el código'),
          paso(KeyRound, 'Escribe las 6 cifras'),
        ],
      },
      {
        titulo: 'Si perdiste tu celular',
        pasos: [
          paso(MessageCircle, 'Avisa a quien administra tu empresa'),
          paso(Send, 'Pide un enlace nuevo'),
          paso(KeyRound, 'Crea otra contraseña'),
        ],
      },
    ],
    reglas: [
      regla(Timer, 'Al cerrar la pestaña vuelves a ingresar'),
      regla(ShieldCheck, 'Qué puede hacer cada rol', ROLES),
    ],
  },
};

export function coincideGuia(
  nombre: string,
  guia: GuiaDePantalla,
  busqueda: string,
  trato: Trato,
): boolean {
  const textos = [
    nombre,
    guia.proposito,
    ...guia.tareas.flatMap(({ titulo, pasos }) => [titulo, ...pasos.map(({ texto }) => texto)]),
    ...guia.reglas.map(({ texto }) => texto),
  ];
  return contiene(conVocabulario(textos.join(' '), trato), busqueda);
}
