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
  Download,
  Eye,
  HandHeart,
  History,
  Info,
  Lightbulb,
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
  Sparkles,
  Tag,
  Target,
  TicketPercent,
  Timer,
  ToggleRight,
  TriangleAlert,
  Upload,
  UserPlus,
  UserX,
  UtensilsCrossed,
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
          paso(Scale, 'Compara cada día con tu promedio'),
        ],
      },
      {
        titulo: 'Llevar tus ventas a Excel',
        pasos: [
          paso(CalendarRange, 'Elige las fechas'),
          paso(Download, 'Toca Descargar y elige Excel o PDF'),
        ],
      },
    ],
    reglas: [
      regla(Percent, 'Recargo al consumo', '/configuracion/recargo'),
      regla(Info, 'La venta neta no incluye IGV ni propinas'),
    ],
  },
  pronostico: {
    proposito: 'Cuánto esperas vender y qué días se salieron de lo habitual.',
    tareas: [
      {
        titulo: 'Preparar la semana',
        pasos: [
          paso(Store, 'Elige el local'),
          paso(ChartSpline, 'Mira la venta esperada de cada día'),
          paso(MousePointerClick, 'Elige un día para verlo por hora'),
        ],
      },
      {
        titulo: 'Revisar un día distinto',
        pasos: [
          paso(TriangleAlert, 'Abre Fuera de lo habitual'),
          paso(Eye, 'Averigua qué pasó y toca Ya lo revisé'),
        ],
      },
    ],
    reglas: [
      regla(Info, 'Sale de tus ventas recientes y los feriados'),
      regla(CircleHelp, 'Es una referencia: tú decides'),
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
          paso(Eye, 'Ábrelo y lee qué pasó y qué hacer'),
          paso(BadgeCheck, 'Sigue vendiendo: la caja no se detiene'),
        ],
      },
      {
        titulo: 'Corregir una boleta o factura',
        pasos: [
          paso(ReceiptText, 'Abre el comprobante'),
          paso(Pencil, 'Toca lo que necesitas corregir'),
          paso(BadgeCheck, 'Escribe el motivo y confirma'),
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
  revisiones: {
    proposito: 'Lo que no cuadró y conviene mirar.',
    tareas: [
      {
        titulo: 'Atender un caso',
        pasos: [
          paso(Eye, 'Ábrelo y lee qué pasó'),
          paso(ListChecks, 'Sigue lo que dice Qué hacer'),
          paso(Pencil, 'Toca Marcar como resuelto y cuenta qué revisaste'),
        ],
      },
    ],
    reglas: [
      regla(Lock, 'Resolver un caso no cambia la venta'),
      regla(History, 'Queda quién lo resolvió y su nota'),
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
        titulo: 'Subir tu carta desde Excel',
        pasos: [
          paso(Download, 'Descarga la plantilla'),
          paso(Pencil, 'Escribe tus platos y precios'),
          paso(Upload, 'Sube el archivo y mira qué corregir'),
          paso(Save, 'Cuando todo esté bien, guarda'),
        ],
      },
      {
        titulo: 'Armar un combo',
        pasos: [
          paso(UtensilsCrossed, 'Abre Combos y toca Nuevo combo'),
          paso(Plus, 'Agrega sus platos y los cambios permitidos'),
          paso(Tag, 'Ponle un solo precio'),
        ],
      },
      {
        titulo: 'Crear una promoción',
        pasos: [
          paso(TicketPercent, 'Abre Promociones y toca Nueva'),
          paso(CalendarRange, 'Elige qué da y cuándo'),
          paso(ToggleRight, 'Enciende Pide un cupón si usas códigos'),
          paso(ChartSpline, 'Revisa Resultados'),
        ],
      },
      {
        titulo: 'Sugerir algo más al vender',
        pasos: [
          paso(Lightbulb, 'Abre Sugerencias'),
          paso(Plus, 'Elige qué ofrecer con cada plato'),
          paso(Eye, 'Mira qué se pide junto en tu local'),
        ],
      },
      {
        titulo: 'Que un extra descuente insumos',
        pasos: [
          paso(ListChecks, 'Abre Opciones y elige un grupo'),
          paso(Scale, 'Toca los insumos de la opción'),
          paso(Pencil, 'Elige qué suma o quita'),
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
          paso(MousePointerClick, 'Toca una clase para ver solo esas'),
        ],
      },
      {
        titulo: 'Pedir a la cocina central',
        pasos: [
          paso(Store, 'Elige un local y abre Cocina central'),
          paso(Plus, 'Toca Nuevo pedido'),
          paso(Eye, 'Cuando llegue, ábrelo y toca Recibir'),
          paso(Pencil, 'Corrige lo que no llegó y explica por qué'),
        ],
      },
    ],
    reglas: [
      regla(Target, 'Aviso por alza de precio', METAS),
      regla(ClipboardCheck, 'Los insumos por conteo solo cambian con un inventario'),
    ],
  },
  compras: {
    proposito: 'Lo que pides, lo que llega y lo que debes.',
    tareas: [
      {
        titulo: 'Pedir a un proveedor',
        pasos: [
          paso(Store, 'Elige un local y abre Órdenes'),
          paso(Plus, 'Toca Nueva orden'),
          paso(Boxes, 'Escribe qué pides y a qué precio'),
          paso(Save, 'Guarda y envíale su pedido'),
        ],
      },
      {
        titulo: 'Recibir lo que pediste',
        pasos: [
          paso(Eye, 'Abre la orden'),
          paso(BadgeCheck, 'Toca Recibir'),
          paso(Pencil, 'Deja solo lo que llegó'),
          paso(Save, 'Guarda: el stock sube'),
        ],
      },
      {
        titulo: 'Registrar una compra sin orden',
        pasos: [
          paso(ReceiptText, 'Abre Recibidas'),
          paso(Plus, 'Toca Registrar compra'),
          paso(Pencil, 'Copia los precios del comprobante'),
          paso(Save, 'Guarda: el stock sube'),
        ],
      },
      {
        titulo: 'Pagar a un proveedor',
        pasos: [
          paso(CalendarRange, 'Abre Por pagar: primero sale lo que vence antes'),
          paso(Eye, 'Abre la compra'),
          paso(Plus, 'Toca Registrar pago'),
        ],
      },
    ],
    reglas: [
      regla(History, 'Una compra guardada no se cambia'),
      regla(Lock, 'De una caja solo sale efectivo, y con el turno abierto'),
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
          paso(Eye, 'Compáralo con Personal sugerido'),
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
      {
        titulo: 'Llenar una lista de control',
        pasos: [
          paso(Store, 'Elige un local y abre Listas de control'),
          paso(Plus, 'Toca Listas y luego Empezar lista'),
          paso(ClipboardCheck, 'Marca cada punto y toma las fotos'),
          paso(BadgeCheck, 'Firma: después no se cambia'),
        ],
      },
      {
        titulo: 'Saber qué listas faltan',
        pasos: [
          paso(CalendarRange, 'Elige las fechas arriba'),
          paso(ListChecks, 'Abre Listas de control, Cumplimiento'),
          paso(Eye, 'Mira Sin firmar: día, lista y local'),
        ],
      },
      {
        titulo: 'Atender una incidencia',
        pasos: [
          paso(TriangleAlert, 'Abre Incidencias en Listas de control'),
          paso(Eye, 'Ábrela y toca Atender'),
          paso(Save, 'Escribe qué se hizo y resuélvela'),
        ],
      },
    ],
    reglas: [
      regla(Target, 'Meta de costo laboral', METAS),
      regla(HandHeart, 'El recargo se reparte entre todo el personal'),
      regla(ListChecks, 'Qué se revisa en cada lista', '/configuracion/listas-control'),
    ],
  },
  canales: {
    proposito: 'Lo que llega desde tu carta: pedidos, reservas y fila.',
    tareas: [
      {
        titulo: 'Atender un pedido',
        pasos: [
          paso(Store, 'Elige el local'),
          paso(Eye, 'Abre el pedido y toca Confirmar'),
          paso(BadgeCheck, 'Avanza su estado hasta entregarlo'),
        ],
      },
      {
        titulo: 'Anotar una reserva por teléfono',
        pasos: [
          paso(CalendarRange, 'Abre Reservas y toca Nueva reserva'),
          paso(Copy, 'Copia su enlace y compártelo'),
        ],
      },
      {
        titulo: 'Manejar la fila',
        pasos: [
          paso(Plus, 'Abre Fila y agrega al grupo'),
          paso(Smartphone, 'Toca Avisar que hay mesa'),
          paso(BadgeCheck, 'Anota si se sentó o se fue'),
        ],
      },
    ],
    reglas: [
      regla(ToggleRight, 'Qué se puede pedir', '/configuracion/canales'),
      regla(Timer, 'Horas de reserva y fila', '/configuracion/reservas'),
      regla(Settings, 'Códigos QR', '/configuracion/codigos-qr'),
      regla(Tag, 'Zonas y tarifas', '/configuracion/zonas-reparto'),
      regla(Info, 'El pago es en caja o al recibir'),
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
          paso(Scale, 'Compara el margen cotizado con el real'),
        ],
      },
    ],
    reglas: [
      regla(Pencil, 'Solo un borrador cambia sus platos y precios'),
      regla(Settings, 'Código y pie de las cotizaciones', '/personalizacion/documentos'),
      regla(BookOpen, 'El costo sale de tus recetas vigentes'),
      regla(TicketPercent, 'Cada plato recibe una sola promoción: la mejor'),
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
        titulo: 'Dar puntos',
        pasos: [
          paso(Sparkles, 'Abre Puntos y toca Configurar'),
          paso(Pencil, 'Di cuánto se gana y cuánto vale'),
          paso(Eye, 'Abre un cliente para ver los suyos'),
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
      {
        titulo: 'Producir en la cocina central',
        pasos: [
          paso(Plus, 'Abre Cocina central y toca Registrar lote'),
          paso(Scale, 'Escribe cuánto salió de verdad'),
          paso(Send, 'Abre un pedido y despáchalo'),
        ],
      },
      {
        titulo: 'Sumar una franquicia',
        pasos: [
          paso(Send, 'Invítala con su RUC'),
          paso(KeyRound, 'Envíale el código'),
          paso(BookOpen, 'Publica tu carta'),
        ],
      },
      {
        titulo: 'Preparar una regalía',
        pasos: [
          paso(Eye, 'Abre la franquicia'),
          paso(CalendarRange, 'Elige un mes terminado'),
          paso(ReceiptText, 'Revisa el importe y toca Preparar'),
        ],
      },
    ],
    reglas: [
      regla(Store, 'Tus locales', LOCALES),
      regla(Target, 'Metas de cada local', METAS),
      regla(Lock, 'Solo ves los totales que cada franquicia comparte'),
      regla(ReceiptText, 'Preparar una regalía no emite su factura'),
    ],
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
        titulo: 'Conectar con SUNAT',
        pasos: [
          paso(MessageCircle, 'Consigue tu certificado y un usuario SOL'),
          paso(ReceiptText, 'Entra a SUNAT y toca Ingresar datos'),
          paso(BadgeCheck, 'Revisa que el envío diga encendido'),
        ],
      },
      {
        titulo: 'Activar el programa del local',
        pasos: [
          paso(Store, 'Abre el local en Programa del local'),
          paso(KeyRound, 'Crea su código: dura 15 minutos'),
          paso(Pencil, 'Escríbelo al instalar el programa'),
          paso(BadgeCheck, 'Prueba cada impresora desde la misma pantalla'),
        ],
      },
      {
        titulo: 'Activar el equipo de una caja',
        pasos: [
          paso(Smartphone, 'Abre la caja en Equipos'),
          paso(KeyRound, 'Crea su código: dura 15 minutos'),
          paso(Pencil, 'Escríbelo en el equipo'),
        ],
      },
      {
        titulo: 'Activar la tableta de un mozo o de la cocina',
        pasos: [
          paso(Smartphone, 'En Equipos, toca Activar equipo'),
          paso(Store, 'Elige el local y quién lo usará'),
          paso(Pencil, 'Escribe el código en la tableta'),
        ],
      },
      {
        titulo: 'Si un equipo se pierde o se daña',
        pasos: [
          paso(Smartphone, 'Abre su caja en Equipos'),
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
      {
        titulo: 'Abrir otro local igual',
        pasos: [
          paso(Eye, 'Abre el local que quieres repetir'),
          paso(Copy, 'Toca Copiar y revisa qué se copia'),
          paso(Save, 'Escribe sus datos y créalo'),
          paso(ListChecks, 'Crea sus cajas, mesas e impresoras'),
        ],
      },
      {
        titulo: 'Unirte a una marca',
        pasos: [
          paso(KeyRound, 'Abre Mi marca y escribe el código'),
          paso(Eye, 'Revisa las condiciones'),
          paso(ToggleRight, 'Decide si compartes tus ventas'),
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
