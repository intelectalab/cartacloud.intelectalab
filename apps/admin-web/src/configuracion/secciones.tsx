import {
  Bike,
  Building2,
  CalendarClock,
  CircleHelp,
  FileCheck2,
  Flame,
  Handshake,
  History,
  KeyRound,
  Landmark,
  ListChecks,
  Mail,
  MapPin,
  MonitorSmartphone,
  PackageOpen,
  Percent,
  Plug,
  Printer,
  QrCode,
  Server,
  Smartphone,
  Sofa,
  Table2,
  TabletSmartphone,
  Target,
  TrendingUp,
  UserCog,
  WalletCards,
  type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { MiMarca } from '../cadena/MiMarca';
import { PlantillasDeListas } from '../cadena/PlantillasDeListas';
import { CodigosQr } from '../canales/CodigosQr';
import { Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { Tarjeta } from '../componentes/Tarjeta';
import { EquiposDelSalon } from '../equipos/EquiposDelSalon';
import { ListaDeEquipos } from '../equipos/ListaDeEquipos';
import type { EntradaDelIndice } from '../estructura/ConIndice';
import { SeccionDeCampos, type Seccion } from '../formulario/SeccionDeCampos';
import { ListaDeNodos } from '../nodo/ListaDeNodos';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { HORAS_DEL_DIA } from '../util/fechas';
import { Historial } from './Historial';
import { Impuestos } from './Impuestos';
import { Plan } from './Plan';
import { Sunat } from './Sunat';

const definir = (seccion: Omit<Seccion, 'ruta'>): Seccion => ({
  ...seccion,
  ruta: 'configuracion',
});

export const SECCIONES_CON_CAMPOS = {
  empresa: definir({
    id: 'empresa',
    titulo: 'Datos de la empresa',
    explica: 'Aparecen en tus comprobantes y documentos. El RUC no se cambia desde aquí.',
    campos: [
      {
        clave: 'razon_social',
        etiqueta: 'Razón social',
        tipo: 'texto',
        obligatorio: true,
        maximo: 200,
      },
      { clave: 'nombre_comercial', etiqueta: 'Nombre comercial', tipo: 'texto', maximo: 200 },
    ],
  }),
  canales: definir({
    id: 'canales',
    titulo: 'Carta y pedidos',
    explica: 'Lo que {el cliente} puede hacer desde tu carta en su celular.',
    porLocal: true,
    fabrica: {
      carta_publica: false,
      pide_en_mesa: false,
      confirma_mozo: true,
      pide_para_llevar: false,
      pide_delivery: false,
      delivery_minimo_cent: 0,
      pide_autopedido: false,
    },
    campos: [
      { clave: 'carta_publica', etiqueta: 'Mostrar la carta', tipo: 'interruptor' },
      { clave: 'pide_en_mesa', etiqueta: 'Pedir desde la mesa', tipo: 'interruptor' },
      {
        clave: 'confirma_mozo',
        etiqueta: 'El mozo confirma antes de enviar a cocina',
        tipo: 'interruptor',
      },
      {
        clave: 'pide_para_llevar',
        etiqueta: 'Pedir para llevar',
        tipo: 'interruptor',
        ayuda: 'Solo salen los platos con precio en su lista de para llevar.',
      },
      {
        clave: 'pide_delivery',
        etiqueta: 'Pedir delivery',
        tipo: 'interruptor',
        ayuda: 'Necesita una zona de reparto y platos con precio en su lista de delivery.',
      },
      {
        clave: 'delivery_minimo_cent',
        etiqueta: 'Pedido mínimo para delivery',
        tipo: 'decimal',
        decimales: 2,
        maximo: 1000000,
        unidad: 'soles',
        obligatorio: true,
      },
      {
        clave: 'pide_autopedido',
        etiqueta: 'Pedir en una tablet del local',
        tipo: 'interruptor',
        ayuda: 'Se paga en caja. El pago con tarjeta y en línea todavía no está disponible.',
      },
    ],
  }),
  reservas: definir({
    id: 'canales',
    titulo: 'Reservas y fila',
    explica:
      'Se reservan las mesas de cada ambiente. La espera se calcula con tus mesas atendidas.',
    porLocal: true,
    fabrica: {
      recibe_reservas: false,
      reserva_cada_min: 30,
      reserva_dura_min: 120,
      reserva_antes_min: 60,
      reserva_dias: 30,
      reserva_confirma_local: true,
      usa_fila: false,
    },
    campos: [
      { clave: 'recibe_reservas', etiqueta: 'Recibir reservas', tipo: 'interruptor' },
      {
        clave: 'reserva_desde',
        etiqueta: 'Primera hora',
        tipo: 'lista',
        opciones: HORAS_DEL_DIA,
        mitad: true,
      },
      {
        clave: 'reserva_hasta',
        etiqueta: 'Última hora',
        tipo: 'lista',
        opciones: HORAS_DEL_DIA,
        mitad: true,
      },
      {
        clave: 'reserva_cada_min',
        etiqueta: 'Una hora cada',
        tipo: 'entero',
        minimo: 15,
        maximo: 240,
        unidad: 'minutos',
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'reserva_dura_min',
        etiqueta: 'La mesa se guarda por',
        tipo: 'entero',
        minimo: 30,
        maximo: 480,
        unidad: 'minutos',
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'reserva_antes_min',
        etiqueta: 'Reservar con anticipación de',
        tipo: 'entero',
        maximo: 10080,
        unidad: 'minutos',
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'reserva_dias',
        etiqueta: 'Reservar hasta dentro de',
        tipo: 'entero',
        minimo: 1,
        maximo: 365,
        unidad: 'días',
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'reserva_confirma_local',
        etiqueta: 'El local confirma cada reserva',
        tipo: 'interruptor',
      },
      { clave: 'usa_fila', etiqueta: 'Usar la fila de espera', tipo: 'interruptor' },
    ],
  }),
  recargo: definir({
    id: 'recargo',
    titulo: 'Recargo al consumo',
    explica: 'Se cobra en una línea aparte, no es venta y se reparte entre el personal del local.',
    porLocal: true,
    fabrica: { recargo_consumo_bp: 0 },
    campos: [
      {
        clave: 'recargo_consumo_bp',
        etiqueta: 'Porcentaje',
        tipo: 'decimal',
        decimales: 2,
        maximo: 1300,
        unidad: '%',
        obligatorio: true,
        ayuda: 'Hasta 13 %. Escribe 0 para no cobrarlo.',
      },
      {
        clave: 'recargo_texto',
        etiqueta: 'Texto que lo informa',
        tipo: 'parrafo',
        maximo: 300,
        ayuda: 'Debe estar visible en el local y en la lista de precios.',
      },
    ],
  }),
  metas: definir({
    id: 'metas',
    titulo: 'Metas y alertas',
    explica: 'Con estos valores el panel decide qué necesita tu atención.',
    porLocal: true,
    fabrica: {
      factor_popularidad_bp: 7000,
      horas_sin_subir: 12,
    },
    campos: [
      {
        clave: 'meta_laboral_bp',
        etiqueta: 'Meta de costo laboral',
        tipo: 'decimal',
        decimales: 2,
        maximo: 10000,
        unidad: '% de la venta',
        mitad: true,
      },
      {
        clave: 'meta_insumos_bp',
        etiqueta: 'Meta de costo de insumos',
        tipo: 'decimal',
        decimales: 2,
        maximo: 10000,
        unidad: '% de la venta',
        mitad: true,
      },
      {
        clave: 'factor_popularidad_bp',
        etiqueta: 'Plato popular desde',
        tipo: 'decimal',
        decimales: 2,
        maximo: 20000,
        unidad: '% de lo habitual',
        obligatorio: true,
        ayuda:
          'Un plato es popular si vende al menos esta parte de lo que vende un plato promedio de tu carta.',
      },
      {
        clave: 'horas_sin_subir',
        etiqueta: 'Avisar si una caja no sube ventas en',
        tipo: 'entero',
        minimo: 1,
        maximo: 72,
        unidad: 'horas',
        obligatorio: true,
        ayuda: 'Los comprobantes tienen un plazo para llegar a SUNAT.',
      },
    ],
  }),
  alertaDePrecio: definir({
    id: 'alerta-precio',
    titulo: 'Aviso de precios',
    explica:
      'Compara cada compra con la anterior del mismo local. El porcentaje vale para toda tu empresa.',
    fabrica: { alerta_precio_bp: 1000 },
    campos: [
      {
        clave: 'alerta_precio_bp',
        etiqueta: 'Avisar si un insumo sube más de',
        tipo: 'decimal',
        decimales: 2,
        maximo: 10000,
        unidad: '%',
        obligatorio: true,
        ayuda: 'De 0 a 100. Con 0 te avisa ante cualquier subida.',
      },
    ],
  }),
  ayuda: definir({
    id: 'ayuda',
    titulo: 'Autoayuda',
    explica: 'Controla el botón de ayuda y la página Autoayuda para todas las personas.',
    fabrica: { ayuda_encendida: true },
    campos: [
      { clave: 'ayuda_encendida', etiqueta: 'Mostrar la ayuda en el panel', tipo: 'interruptor' },
    ],
  }),
} satisfies Record<string, Seccion>;

const enEspera = (
  titulo: string,
  icono: LucideIcon,
  espera: string,
  explica: string,
): ReactNode => (
  <Tarjeta titulo={titulo} explica={explica}>
    <Vacio icono={icono} titulo={espera} />
  </Tarjeta>
);

export const SECCIONES: readonly EntradaDelIndice[] = [
  {
    id: 'empresa',
    grupo: 'Negocio',
    nombre: 'Datos de la empresa',
    icono: Building2,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.empresa} />,
  },
  {
    id: 'locales',
    grupo: 'Negocio',
    nombre: 'Locales',
    icono: MapPin,
    contenido: (
      <Tarjeta titulo="Locales">
        <ListaDeRecurso recurso="locales" icono={MapPin} />
      </Tarjeta>
    ),
  },
  {
    id: 'plan',
    grupo: 'Negocio',
    nombre: 'Plan',
    icono: PackageOpen,
    contenido: <Plan />,
  },
  {
    id: 'mi-marca',
    grupo: 'Negocio',
    nombre: 'Mi marca',
    icono: Handshake,
    contenido: <MiMarca />,
  },
  {
    id: 'salon',
    grupo: 'Atención',
    nombre: 'Salón y mesas',
    icono: Sofa,
    contenido: (
      <Pestanas
        nombre="Salón y mesas"
        pestanas={[
          {
            id: 'ambientes',
            nombre: 'Ambientes',
            contenido: <ListaDeRecurso recurso="ambientes" icono={Sofa} />,
          },
          {
            id: 'mesas',
            nombre: 'Mesas',
            contenido: <ListaDeRecurso recurso="mesas" icono={Table2} />,
          },
        ]}
      />
    ),
  },
  {
    id: 'cocina',
    grupo: 'Atención',
    nombre: 'Cocina e impresión',
    icono: Flame,
    contenido: (
      <Pestanas
        nombre="Cocina e impresión"
        pestanas={[
          {
            id: 'areas',
            nombre: 'Áreas de preparación',
            contenido: <ListaDeRecurso recurso="areas" icono={Flame} />,
          },
          {
            id: 'impresoras',
            nombre: 'Impresoras',
            contenido: <ListaDeRecurso recurso="impresoras" icono={Printer} />,
          },
        ]}
      />
    ),
  },
  {
    id: 'programa-local',
    grupo: 'Atención',
    nombre: 'Programa del local',
    icono: Server,
    contenido: (
      <Tarjeta
        titulo="Programa del local"
        explica="Se instala en una computadora que queda encendida en el local. Imprime las comandas y une a los mozos con la caja aunque se caiga internet."
      >
        <ListaDeNodos />
      </Tarjeta>
    ),
  },
  {
    id: 'canales',
    grupo: 'Atención',
    nombre: 'Carta y pedidos',
    icono: Smartphone,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.canales} />,
  },
  {
    id: 'reservas',
    grupo: 'Atención',
    nombre: 'Reservas y fila',
    icono: CalendarClock,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.reservas} />,
  },
  {
    id: 'codigos-qr',
    grupo: 'Atención',
    nombre: 'Códigos QR',
    icono: QrCode,
    contenido: <CodigosQr />,
  },
  {
    id: 'zonas-reparto',
    grupo: 'Atención',
    nombre: 'Zonas de reparto',
    icono: Bike,
    contenido: (
      <Tarjeta titulo="Zonas de reparto" explica="A dónde llevas y cuánto cobras por el envío.">
        <ListaDeRecurso recurso="zonas" icono={Bike} />
      </Tarjeta>
    ),
  },
  {
    id: 'impuestos',
    grupo: 'Dinero e impuestos',
    nombre: 'Impuestos',
    icono: Landmark,
    contenido: <Impuestos />,
  },
  {
    id: 'cajas',
    grupo: 'Dinero e impuestos',
    nombre: 'Cajas',
    icono: MonitorSmartphone,
    contenido: (
      <Tarjeta
        titulo="Cajas"
        explica="Cada caja cobra las mesas de sus ambientes. Sus series se asignan al activar el equipo que la usa."
      >
        <ListaDeRecurso recurso="cajas" icono={MonitorSmartphone} />
      </Tarjeta>
    ),
  },
  {
    id: 'equipos',
    grupo: 'Dinero e impuestos',
    nombre: 'Equipos',
    icono: TabletSmartphone,
    contenido: (
      <>
        <Tarjeta
          titulo="Equipos de caja"
          explica="Cada caja usa un solo equipo a la vez. Actívalo con un código y revócalo si se pierde o se daña."
        >
          <ListaDeEquipos />
        </Tarjeta>
        <EquiposDelSalon />
      </>
    ),
  },
  {
    id: 'pagos',
    grupo: 'Dinero e impuestos',
    nombre: 'Medios de pago',
    icono: WalletCards,
    contenido: enEspera(
      'Medios de pago',
      WalletCards,
      'Tus medios de pago aparecerán aquí',
      'Efectivo, tarjeta, Yape, Plin, transferencia y otros, por local.',
    ),
  },
  {
    id: 'recargo',
    grupo: 'Dinero e impuestos',
    nombre: 'Recargo al consumo',
    icono: Percent,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.recargo} />,
  },
  {
    id: 'metas',
    grupo: 'Control',
    nombre: 'Metas y alertas',
    icono: Target,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.metas} />,
  },
  {
    id: 'alerta-precio',
    grupo: 'Control',
    nombre: 'Aviso de precios',
    icono: TrendingUp,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.alertaDePrecio} />,
  },
  {
    id: 'listas-control',
    grupo: 'Control',
    nombre: 'Listas de control',
    icono: ListChecks,
    contenido: <PlantillasDeListas />,
  },
  {
    id: 'usuarios',
    grupo: 'Personas y acceso',
    nombre: 'Personas',
    icono: UserCog,
    contenido: (
      <Tarjeta titulo="Personas">
        <ListaDeRecurso recurso="usuarios" icono={UserCog} />
      </Tarjeta>
    ),
  },
  {
    id: 'roles',
    grupo: 'Personas y acceso',
    nombre: 'Roles y permisos',
    icono: KeyRound,
    contenido: (
      <Tarjeta
        titulo="Roles y permisos"
        explica="Un rol reúne permisos y topes. De los roles de fábrica solo se cambian los topes: para cambiar permisos, crea una copia."
      >
        <ListaDeRecurso recurso="roles" icono={KeyRound} />
      </Tarjeta>
    ),
  },
  {
    id: 'correo',
    grupo: 'Conexiones',
    nombre: 'Correo',
    icono: Mail,
    contenido: enEspera(
      'Correo',
      Mail,
      'Tu correo de envío aparecerá aquí',
      'Desde qué dirección salen tus comprobantes y cotizaciones.',
    ),
  },
  {
    id: 'sunat',
    grupo: 'Conexiones',
    nombre: 'SUNAT',
    icono: FileCheck2,
    contenido: <Sunat />,
  },
  {
    id: 'integraciones',
    grupo: 'Conexiones',
    nombre: 'Integraciones',
    icono: Plug,
    contenido: enEspera(
      'Integraciones',
      Plug,
      'Tus conexiones aparecerán aquí',
      'WhatsApp, consulta de RUC y DNI, y marketplaces.',
    ),
  },
  {
    id: 'ayuda',
    grupo: 'Sistema',
    nombre: 'Autoayuda',
    icono: CircleHelp,
    contenido: <SeccionDeCampos seccion={SECCIONES_CON_CAMPOS.ayuda} />,
  },
  {
    id: 'historial',
    grupo: 'Sistema',
    nombre: 'Historial',
    icono: History,
    contenido: <Historial />,
  },
];
