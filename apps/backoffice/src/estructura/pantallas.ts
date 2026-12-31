import type { GuiaDePantalla } from '@panel/ayuda/guias';
import {
  BellRing,
  CalendarDays,
  CalendarRange,
  ChartColumnIncreasing,
  Download,
  IdCard,
  KeyRound,
  Mail,
  PhoneCall,
  Sparkles,
  Store,
  UserPlus,
  CircleHelp,
  Eye,
  FilePlus2,
  Globe,
  ListFilter,
  MessageSquareText,
  MousePointerClick,
  Search,
  Send,
  ShieldCheck,
  ArrowUpDown,
  Archive,
  Plus,
  Save,
  UsersRound,
  type LucideIcon,
  Hand,
  Pencil,
} from 'lucide-react';

export interface Pantalla {
  id: string;
  ruta: string;
  nombre: string;
  icono: LucideIcon;
  guia?: GuiaDePantalla;
}

export const PANTALLAS: readonly Pantalla[] = [
  {
    id: 'restaurantes',
    ruta: '/restaurantes',
    nombre: 'Restaurantes',
    icono: Store,
    guia: {
      proposito: 'Aquí das de alta a cada restaurante y cuidas su suscripción.',
      tareas: [
        {
          titulo: 'Dar de alta un restaurante',
          pasos: [
            { icono: Plus, texto: 'Toca Nuevo restaurante y escribe su RUC y su plan.' },
            { icono: UserPlus, texto: 'Escribe el nombre y el correo de su administrador.' },
            { icono: Send, texto: 'Copia el enlace y envíaselo para que cree su contraseña.' },
          ],
        },
        {
          titulo: 'Cambiar su suscripción',
          pasos: [
            { icono: MousePointerClick, texto: 'Ábrelo y toca Cambiar suscripción.' },
            { icono: MessageSquareText, texto: 'Elige el plan o el estado y escribe el motivo.' },
          ],
        },
        {
          titulo: 'Entregarle sus datos',
          pasos: [
            { icono: Download, texto: 'En su ficha, toca Descargar datos y escribe el motivo.' },
          ],
        },
      ],
      reglas: [
        {
          icono: Eye,
          texto: 'En solo lectura consulta y descarga, pero no guarda ni emite comprobantes.',
        },
        { icono: ShieldCheck, texto: 'Cada cambio y cada descarga quedan con tu nombre.' },
      ],
    },
  },
  {
    id: 'alertas',
    ruta: '/alertas',
    nombre: 'Alertas',
    icono: BellRing,
    guia: {
      proposito: 'Te muestra los locales que llevan tres días seguidos sin facturar.',
      tareas: [
        {
          titulo: 'Atender una alerta',
          pasos: [
            { icono: PhoneCall, texto: 'Llama al restaurante y pregunta qué pasó.' },
            { icono: MessageSquareText, texto: 'Toca el lápiz y escribe lo que te dijeron.' },
          ],
        },
      ],
      reglas: [
        { icono: CalendarDays, texto: 'Los feriados no cuentan como días sin facturar.' },
        { icono: ShieldCheck, texto: 'Si el local vuelve a facturar, se cierra sola.' },
      ],
    },
  },
  {
    id: 'numeros',
    ruta: '/numeros',
    nombre: 'Números del mes',
    icono: ChartColumnIncreasing,
    guia: {
      proposito: 'Seis números para saber cómo va CartaCloud, comparados con el mes anterior.',
      tareas: [
        {
          titulo: 'Completar el ingreso mensual',
          pasos: [
            { icono: Store, texto: 'Abre el restaurante y toca Cambiar suscripción.' },
            { icono: Save, texto: 'Escribe la mensualidad que acordaste.' },
          ],
        },
      ],
      reglas: [],
    },
  },
  {
    id: 'inteligencia',
    ruta: '/inteligencia',
    nombre: 'Inteligencia artificial',
    icono: Sparkles,
    guia: {
      proposito: 'Conecta OpenAI y controla cuánto gasta cada restaurante.',
      tareas: [
        {
          titulo: 'Escribir la clave',
          pasos: [
            { icono: KeyRound, texto: 'Toca Escribir la clave y pégala completa.' },
            { icono: ShieldCheck, texto: 'La probamos y, si funciona, queda guardada.' },
          ],
        },
        {
          titulo: 'Cambiar un tope',
          pasos: [{ icono: MousePointerClick, texto: 'En Tope por plan, toca Cambiar.' }],
        },
      ],
      reglas: [
        { icono: Eye, texto: 'La clave no se vuelve a mostrar. Si la pierdes, crea otra.' },
        { icono: Store, texto: 'Sin clave, los restaurantes siguen vendiendo con normalidad.' },
      ],
    },
  },
  {
    id: 'correo',
    ruta: '/correo',
    nombre: 'Correo',
    icono: Mail,
    guia: {
      proposito: 'Conecta Elastic Email para que los avisos salgan solos.',
      tareas: [
        {
          titulo: 'Encender el correo',
          pasos: [
            { icono: Mail, texto: 'Toca Conectar y elige clave API o SMTP.' },
            { icono: KeyRound, texto: 'Pega la clave y escribe quién envía.' },
            { icono: Send, texto: 'Prueba y guarda. Luego revisa tu bandeja.' },
          ],
        },
        {
          titulo: 'Revisar un correo que no salió',
          pasos: [
            { icono: ListFilter, texto: 'En Últimos correos, filtra por No salió.' },
            { icono: Eye, texto: 'Lee el detalle: dice qué corregir.' },
          ],
        },
      ],
      reglas: [
        {
          icono: BellRing,
          texto: 'Salen: enlaces de acceso, interesados, locales sin facturar y el resumen diario.',
        },
        { icono: ShieldCheck, texto: 'La clave queda cifrada y no se vuelve a mostrar.' },
        { icono: Store, texto: 'Apagado, los restaurantes siguen vendiendo con normalidad.' },
      ],
    },
  },
  {
    id: 'interesados',
    ruta: '/interesados',
    nombre: 'Interesados',
    icono: UsersRound,
    guia: {
      proposito: 'Aquí llega cada persona que pide una demo en el sitio web.',
      tareas: [
        {
          titulo: 'Atender a un interesado',
          pasos: [
            { icono: MousePointerClick, texto: 'Ábrelo desde la lista.' },
            { icono: Send, texto: 'Llámalo o escríbele por WhatsApp.' },
            { icono: MessageSquareText, texto: 'Toca Dar seguimiento y anota qué pasó.' },
            { icono: CalendarDays, texto: 'Elige cuándo volver a contactarlo.' },
          ],
        },
        {
          titulo: 'Encontrar a alguien',
          pasos: [
            { icono: Search, texto: 'Busca por nombre, teléfono o local.' },
            { icono: ListFilter, texto: 'Filtra por origen, plan, locales o seguimiento.' },
          ],
        },
        {
          titulo: 'Moverlo de etapa',
          pasos: [
            {
              icono: MousePointerClick,
              texto: 'En el tablero, arrastra su tarjeta a otra columna.',
            },
            { icono: Hand, texto: 'En el celular, mantenla presionada y arrástrala.' },
            { icono: Pencil, texto: 'También puedes tocar el lápiz y elegir la etapa.' },
            { icono: MessageSquareText, texto: 'Si se perdió, di por qué.' },
          ],
        },
        {
          titulo: 'Descargar la lista',
          pasos: [{ icono: Download, texto: 'Filtra lo que necesitas y toca Descargar.' }],
        },
      ],
      reglas: [
        { icono: ShieldCheck, texto: 'Las notas no se borran: quedan con tu nombre y la hora.' },
        { icono: Eye, texto: 'Cada descarga queda registrada con tu nombre.' },
      ],
    },
  },
  {
    id: 'sitio',
    ruta: '/sitio',
    nombre: 'Sitio web',
    icono: Globe,
    guia: {
      proposito: 'Cambia los textos, el menú, los precios y el blog sin tocar código.',
      tareas: [
        {
          titulo: 'Cambiar una página',
          pasos: [
            { icono: MousePointerClick, texto: 'Ábrela y toca la sección que quieres cambiar.' },
            { icono: Eye, texto: 'Mira el resultado al costado mientras escribes.' },
            { icono: Save, texto: 'Guarda el borrador. Todavía nadie lo ve.' },
            { icono: Send, texto: 'Publica cuando esté listo.' },
          ],
        },
        {
          titulo: 'Escribir en el blog',
          pasos: [
            { icono: FilePlus2, texto: 'En Blog, toca Nuevo artículo.' },
            { icono: Plus, texto: 'Agrega una sección de tipo Escrito y pega tu texto.' },
            { icono: Send, texto: 'Publícalo: aparece primero en el blog.' },
          ],
        },
        {
          titulo: 'Cambiar el menú',
          pasos: [
            { icono: MousePointerClick, texto: 'Abre Menú, contacto y planes.' },
            { icono: ArrowUpDown, texto: 'Agrega, quita u ordena las opciones.' },
            { icono: Send, texto: 'Publica para que se vea en todas las páginas.' },
          ],
        },
      ],
      reglas: [
        { icono: Archive, texto: 'Archivar quita una página del sitio, pero puedes recuperarla.' },
        { icono: ShieldCheck, texto: 'Lo publicado queda en el historial con quién y cuándo.' },
      ],
    },
  },
  {
    id: 'feriados',
    ruta: '/feriados',
    nombre: 'Feriados',
    icono: CalendarRange,
    guia: {
      proposito: 'El calendario que usan las alertas y los pronósticos de venta.',
      tareas: [
        {
          titulo: 'Preparar el año',
          pasos: [
            { icono: CalendarDays, texto: 'Revisa las fechas en el diario oficial.' },
            { icono: Plus, texto: 'Toca Agregar feriado por cada una que falte.' },
          ],
        },
      ],
      reglas: [],
    },
  },
  {
    id: 'equipo',
    ruta: '/equipo',
    nombre: 'Equipo',
    icono: IdCard,
    guia: {
      proposito: 'Decide quién de CartaCloud entra a este panel.',
      tareas: [
        {
          titulo: 'Invitar a alguien',
          pasos: [
            { icono: UserPlus, texto: 'Toca Invitar persona y escribe su correo.' },
            { icono: Send, texto: 'Envíale el enlace para que cree su contraseña.' },
          ],
        },
        {
          titulo: 'Perdió su celular o su contraseña',
          pasos: [
            { icono: KeyRound, texto: 'Dale un enlace nuevo con el lápiz.' },
            { icono: ShieldCheck, texto: 'Al usarlo, vuelve a activar los dos pasos.' },
          ],
        },
      ],
      reglas: [
        { icono: ShieldCheck, texto: 'Todos entran con su contraseña y un código del celular.' },
      ],
    },
  },
  { id: 'ayuda', ruta: '/ayuda', nombre: 'Ayuda', icono: CircleHelp },
];

export const pantallaDe = (ruta: string): Pantalla | undefined =>
  PANTALLAS.find((pantalla) => ruta === pantalla.ruta || ruta.startsWith(`${pantalla.ruta}/`));
