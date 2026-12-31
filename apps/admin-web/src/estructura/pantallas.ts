import {
  BookOpen,
  Boxes,
  CalendarHeart,
  ChartColumnIncreasing,
  ChartSpline,
  CircleHelp,
  CircleUserRound,
  ConciergeBell,
  Contact,
  Gauge,
  LayoutDashboard,
  ListTodo,
  Palette,
  ReceiptText,
  Settings,
  Store,
  TicketX,
  Truck,
  Users,
  type LucideIcon,
} from 'lucide-react';

export interface Pantalla {
  id: string;
  ruta: string;
  nombre: string;
  grupo: string;
  icono: LucideIcon;
  filtros: 'ninguno' | 'local' | 'local_y_periodo';
  fueraDelMenu?: boolean;
}

export const PANTALLAS = [
  {
    id: 'resumen',
    ruta: '/',
    nombre: 'Resumen',
    grupo: 'Operación',
    icono: LayoutDashboard,
    filtros: 'local_y_periodo',
  },
  {
    id: 'ventas',
    ruta: '/ventas',
    nombre: 'Ventas',
    grupo: 'Operación',
    icono: ChartColumnIncreasing,
    filtros: 'local_y_periodo',
  },
  {
    id: 'pronostico',
    ruta: '/pronostico',
    nombre: 'Pronóstico',
    grupo: 'Operación',
    icono: ChartSpline,
    filtros: 'local',
  },
  {
    id: 'caja',
    ruta: '/caja',
    nombre: 'Caja y SUNAT',
    grupo: 'Operación',
    icono: ReceiptText,
    filtros: 'local_y_periodo',
  },
  {
    id: 'anulaciones',
    ruta: '/anulaciones',
    nombre: 'Anulaciones',
    grupo: 'Operación',
    icono: TicketX,
    filtros: 'local_y_periodo',
  },
  {
    id: 'revisiones',
    ruta: '/por-revisar',
    nombre: 'Por revisar',
    grupo: 'Operación',
    icono: ListTodo,
    filtros: 'local',
  },
  {
    id: 'carta',
    ruta: '/carta',
    nombre: 'Carta y margen',
    grupo: 'Costos',
    icono: BookOpen,
    filtros: 'local_y_periodo',
  },
  {
    id: 'insumos',
    ruta: '/insumos',
    nombre: 'Insumos y stock',
    grupo: 'Costos',
    icono: Boxes,
    filtros: 'local_y_periodo',
  },
  {
    id: 'compras',
    ruta: '/compras',
    nombre: 'Compras y pagos',
    grupo: 'Costos',
    icono: Truck,
    filtros: 'local_y_periodo',
  },
  {
    id: 'personal',
    ruta: '/personal',
    nombre: 'Personal',
    grupo: 'Costos',
    icono: Users,
    filtros: 'local_y_periodo',
  },
  {
    id: 'canales',
    ruta: '/canales',
    nombre: 'Pedidos y reservas',
    grupo: 'Ventas',
    icono: ConciergeBell,
    filtros: 'local_y_periodo',
  },
  {
    id: 'eventos',
    ruta: '/eventos',
    nombre: 'Eventos',
    grupo: 'Ventas',
    icono: CalendarHeart,
    filtros: 'local',
  },
  {
    id: 'clientes',
    ruta: '/clientes',
    nombre: 'Clientes',
    grupo: 'Ventas',
    icono: Contact,
    filtros: 'ninguno',
  },
  {
    id: 'red',
    ruta: '/red',
    nombre: 'Red de locales',
    grupo: 'Cadena',
    icono: Store,
    filtros: 'local_y_periodo',
  },
  {
    id: 'impacto',
    ruta: '/impacto',
    nombre: 'Panel de impacto',
    grupo: 'Cadena',
    icono: Gauge,
    filtros: 'local',
  },
  {
    id: 'configuracion',
    ruta: '/configuracion',
    nombre: 'Configuración',
    grupo: 'Sistema',
    icono: Settings,
    filtros: 'local',
  },
  {
    id: 'personalizacion',
    ruta: '/personalizacion',
    nombre: 'Personalización',
    grupo: 'Sistema',
    icono: Palette,
    filtros: 'ninguno',
  },
  {
    id: 'autoayuda',
    ruta: '/autoayuda',
    nombre: 'Autoayuda',
    grupo: 'Sistema',
    icono: CircleHelp,
    filtros: 'ninguno',
  },
  {
    id: 'cuenta',
    ruta: '/cuenta',
    nombre: 'Mi cuenta',
    grupo: 'Sistema',
    icono: CircleUserRound,
    filtros: 'ninguno',
    fueraDelMenu: true,
  },
] as const satisfies readonly Pantalla[];

export type IdDePantalla = (typeof PANTALLAS)[number]['id'];

export function pantallaDe(direccion: string): (typeof PANTALLAS)[number] | undefined {
  return PANTALLAS.find(({ ruta }) =>
    ruta === '/' ? direccion === '/' : direccion === ruta || direccion.startsWith(`${ruta}/`),
  );
}

export function porGrupo<T extends { grupo: string }>(elementos: readonly T[]): [string, T[]][] {
  return [...Map.groupBy(elementos, ({ grupo }) => grupo)];
}
