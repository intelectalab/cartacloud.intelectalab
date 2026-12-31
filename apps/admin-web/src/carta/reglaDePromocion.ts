import type { Registro, DefinicionDeCampo, Borrador } from '../formulario/campos';
import { CANALES, type Fila, type Recurso } from '../recursos/recursos';
import { HORAS_DEL_DIA } from '../util/fechas';
import { fechaCorta, porcentaje, soles } from '../util/formato';

export type TipoDePromocion = 'porcentaje' | 'monto' | 'nxm' | 'precio_fijo';
export type EstadoDePromocion = 'vigente' | 'programada' | 'terminada' | 'archivada';

interface Regla {
  porcentaje_bp: number | null;
  monto_cent: number | null;
  lleva: number | null;
  paga: number | null;
  precio_cent: number | null;
  tope_cent: number | null;
  minimo_cent: number | null;
  producto_ids: number[];
  categoria_ids: number[];
  canales: string[];
  dias: number[];
  hora_desde: string | null;
  hora_hasta: string | null;
}

export type Promocion = Fila & {
  nombre: string;
  tipo: TipoDePromocion;
  regla: Regla;
  desde: string;
  hasta: string | null;
  locales: number[];
  requiere_cupon: boolean;
  usos_maximos: number | null;
  usos_por_cliente: number | null;
  activa: boolean;
  estado: EstadoDePromocion;
  usos: number;
};

export const RECURSO_DE_PROMOCION: Recurso = {
  ruta: 'promociones',
  singular: 'promoción',
  plural: 'promociones',
  genero: 'f',
  titulo: 'nombre',
  base: '/carta/promociones',
  activo: 'activa',
  reactivable: true,
  columnas: [],
  campos: [],
};

export const ESTADOS: Record<EstadoDePromocion, string> = {
  vigente: 'Vigente',
  programada: 'Programada',
  terminada: 'Terminada',
  archivada: 'Archivada',
};

const TIPOS = [
  { valor: 'porcentaje', nombre: 'Porcentaje de descuento' },
  { valor: 'monto', nombre: 'Monto de descuento' },
  { valor: 'nxm', nombre: 'Lleva más y paga menos' },
  { valor: 'precio_fijo', nombre: 'Precio especial' },
];

const DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'].map((nombre, i) => ({
  valor: String(i + 1),
  nombre,
}));

const dinero = (clave: string, etiqueta: string) =>
  ({ clave, etiqueta, tipo: 'decimal', decimales: 2, maximo: 100000000, unidad: 'soles' }) as const;

const TOPE: DefinicionDeCampo = {
  ...dinero('tope_cent', 'Descuento máximo por cuenta'),
  mitad: true,
};

const VALORES: Record<TipoDePromocion, readonly DefinicionDeCampo[]> = {
  porcentaje: [
    {
      clave: 'porcentaje_bp',
      etiqueta: 'Descuento',
      tipo: 'decimal',
      decimales: 2,
      maximo: 10000,
      unidad: '%',
      obligatorio: true,
      mitad: true,
    },
    TOPE,
  ],
  monto: [{ ...dinero('monto_cent', 'Descuento por cuenta'), obligatorio: true }],
  nxm: [
    {
      clave: 'lleva',
      etiqueta: 'Lleva',
      tipo: 'entero',
      minimo: 2,
      maximo: 50,
      obligatorio: true,
      mitad: true,
    },
    {
      clave: 'paga',
      etiqueta: 'Paga',
      tipo: 'entero',
      minimo: 1,
      maximo: 49,
      obligatorio: true,
      mitad: true,
      ayuda: 'Lo gratis es siempre lo de menor precio. Los adicionales se cobran.',
    },
  ],
  precio_fijo: [
    {
      ...dinero('precio_cent', 'Precio de cada plato'),
      obligatorio: true,
      ayuda: 'Los adicionales se cobran aparte.',
    },
  ],
};

const NOMBRE: DefinicionDeCampo = {
  clave: 'nombre',
  etiqueta: 'Nombre',
  tipo: 'texto',
  obligatorio: true,
  maximo: 120,
};
const HASTA: DefinicionDeCampo = {
  clave: 'hasta',
  etiqueta: 'Último día',
  tipo: 'fecha',
  mitad: true,
};
const LIMITES: readonly DefinicionDeCampo[] = [
  {
    clave: 'usos_maximos',
    etiqueta: 'Usos en total',
    tipo: 'entero',
    minimo: 1,
    maximo: 1000000,
    mitad: true,
  },
  {
    clave: 'usos_por_cliente',
    etiqueta: 'Usos por cliente',
    tipo: 'entero',
    minimo: 1,
    maximo: 1000,
    mitad: true,
    ayuda: 'Si lo llenas, la promoción solo se aplica cuando la venta tiene cliente.',
  },
];

export function camposDePromocion(
  borrador: Borrador,
  locales: readonly { id: string; nombre: string }[],
  usada: boolean,
): readonly DefinicionDeCampo[] {
  if (usada) return [NOMBRE, HASTA, ...LIMITES];
  const tipo = (borrador['tipo'] ?? 'porcentaje') as TipoDePromocion;
  return [
    NOMBRE,
    {
      clave: 'tipo',
      etiqueta: 'Qué da',
      tipo: 'lista',
      opciones: TIPOS,
      inicial: 'porcentaje',
      obligatorio: true,
    },
    ...VALORES[tipo],
    { clave: 'desde', etiqueta: 'Primer día', tipo: 'fecha', obligatorio: true, mitad: true },
    HASTA,
    {
      clave: 'categoria_ids',
      etiqueta: 'Categorías',
      tipo: 'de_la_lista',
      recurso: 'categorias',
      ayuda: 'Si no eliges categorías ni platos, vale para toda la carta.',
    },
    { clave: 'producto_ids', etiqueta: 'Platos', tipo: 'de_la_lista', recurso: 'productos' },
    {
      clave: 'dias',
      etiqueta: 'Días',
      tipo: 'varios',
      opciones: DIAS,
      numerica: true,
      ayuda: 'Si no eliges, vale todos los días.',
    },
    {
      clave: 'hora_desde',
      etiqueta: 'Desde las',
      tipo: 'lista',
      opciones: HORAS_DEL_DIA,
      obligatorio: Boolean(borrador['hora_hasta']),
      mitad: true,
      ayuda: 'Cuenta la hora en que se pide, no la del cobro.',
    },
    {
      clave: 'hora_hasta',
      etiqueta: 'Hasta las',
      tipo: 'lista',
      opciones: HORAS_DEL_DIA,
      obligatorio: Boolean(borrador['hora_desde']),
      mitad: true,
    },
    {
      clave: 'canales',
      etiqueta: 'Tipos de venta',
      tipo: 'varios',
      opciones: CANALES,
      ayuda: 'Si no eliges, vale para todos.',
    },
    ...(locales.length > 1
      ? [
          {
            clave: 'locales',
            etiqueta: 'Locales',
            tipo: 'varios',
            opciones: locales.map(({ id, nombre }) => ({ valor: id, nombre })),
            numerica: true,
            ayuda: 'Si no eliges, vale en todos.',
          } as const,
        ]
      : []),
    { ...dinero('minimo_cent', 'Consumo mínimo de la cuenta') },
    ...LIMITES,
    { clave: 'requiere_cupon', etiqueta: 'Pide un cupón', tipo: 'interruptor' },
  ];
}

const DE_LA_REGLA: readonly (keyof Regla)[] = [
  'porcentaje_bp',
  'monto_cent',
  'lleva',
  'paga',
  'precio_cent',
  'tope_cent',
  'minimo_cent',
  'producto_ids',
  'categoria_ids',
  'canales',
  'dias',
  'hora_desde',
  'hora_hasta',
];

export const comoFormulario = ({ regla, ...datos }: Promocion): Registro => ({
  ...datos,
  ...regla,
});

export function comoPromocion(valores: Registro, usada: boolean): Registro {
  if (usada) return valores;
  const regla = Object.fromEntries(DE_LA_REGLA.map((clave) => [clave, valores[clave] ?? null]));
  const datos = Object.fromEntries(
    Object.entries(valores).filter(
      ([clave]) => !(DE_LA_REGLA as readonly string[]).includes(clave),
    ),
  );
  return { ...datos, regla };
}

export function queDa({ tipo, regla }: Pick<Promocion, 'tipo' | 'regla'>): string {
  switch (tipo) {
    case 'porcentaje':
      return `${porcentaje(regla.porcentaje_bp ?? 0)} de descuento`;
    case 'monto':
      return `${soles(regla.monto_cent ?? 0)} de descuento`;
    case 'nxm':
      return `Lleva ${String(regla.lleva)} y paga ${String(regla.paga)}`;
    case 'precio_fijo':
      return `A ${soles(regla.precio_cent ?? 0)}`;
  }
}

export const cuandoRige = ({ desde, hasta }: Pick<Promocion, 'desde' | 'hasta'>): string =>
  hasta === null
    ? `Desde el ${fechaCorta(desde)}`
    : `Del ${fechaCorta(desde)} al ${fechaCorta(hasta)}`;

const nombresEn = (
  opciones: readonly { valor: string; nombre: string }[],
  elegidos: readonly (string | number)[],
): string =>
  opciones
    .filter(({ valor }) => elegidos.map(String).includes(valor))
    .map(({ nombre }) => nombre)
    .join(', ');

export function condicionesDe(
  { regla, locales, usos_maximos, usos_por_cliente, requiere_cupon }: Promocion,
  nombres: {
    platos: ReadonlyMap<string, string>;
    categorias: ReadonlyMap<string, string>;
    locales: readonly { id: string; nombre: string }[];
  },
): { nombre: string; valor: string }[] {
  const { categorias, platos } = nombres;
  const vale = [
    ...regla.categoria_ids.map((id) => categorias.get(String(id)) ?? '–'),
    ...regla.producto_ids.map((id) => platos.get(String(id)) ?? '–'),
  ];
  const horario = [
    regla.hora_desde === null ? '' : `desde las ${regla.hora_desde}`,
    regla.hora_hasta === null ? '' : `hasta las ${regla.hora_hasta}`,
  ].filter(Boolean);
  return [
    { nombre: 'Vale para', valor: vale.join(', ') || 'Toda la carta' },
    { nombre: 'Días', valor: nombresEn(DIAS, regla.dias) || 'Todos' },
    { nombre: 'Horas', valor: horario.join(', ') || 'Todo el día' },
    { nombre: 'Tipos de venta', valor: nombresEn(CANALES, regla.canales) || 'Todos' },
    {
      nombre: 'Locales',
      valor:
        nombresEn(
          nombres.locales.map(({ id, nombre }) => ({ valor: id, nombre })),
          locales,
        ) || 'Todos',
    },
    ...(regla.minimo_cent === null
      ? []
      : [{ nombre: 'Consumo mínimo', valor: soles(regla.minimo_cent) }]),
    ...(regla.tope_cent === null
      ? []
      : [{ nombre: 'Descuento máximo', valor: soles(regla.tope_cent) }]),
    { nombre: 'Usos en total', valor: usos_maximos === null ? 'Sin límite' : String(usos_maximos) },
    {
      nombre: 'Usos por cliente',
      valor: usos_por_cliente === null ? 'Sin límite' : String(usos_por_cliente),
    },
    { nombre: 'Pide un cupón', valor: requiere_cupon ? 'Sí' : 'No' },
  ];
}
