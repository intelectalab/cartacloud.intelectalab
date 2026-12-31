import type { GuiaDePantalla } from '@panel/ayuda/guias';
import {
  CalendarDays,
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
            { icono: ListFilter, texto: 'Filtra por etapa para ver solo los nuevos.' },
          ],
        },
      ],
      reglas: [
        { icono: ShieldCheck, texto: 'Las notas no se borran: quedan con tu nombre y la hora.' },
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
  { id: 'ayuda', ruta: '/ayuda', nombre: 'Ayuda', icono: CircleHelp },
];

export const pantallaDe = (ruta: string): Pantalla | undefined =>
  PANTALLAS.find((pantalla) => ruta === pantalla.ruta || ruta.startsWith(`${pantalla.ruta}/`));
