import type { NombreDeRuta } from '../api/rutas';
import type { DefinicionDeCampo, Registro } from '../formulario/campos';
import { comoTexto } from '../formulario/campos';
import { HORAS_DEL_DIA } from '../util/fechas';
import { fechaCorta, numero, porcentaje, soles } from '../util/formato';

export type Fila = Registro & { id: number | string };

export interface ColumnaDeRecurso {
  clave: string;
  titulo: string;
  numerica?: boolean;
  formato?: (valor: unknown, fila: Fila) => string;
}

export interface Recurso {
  ruta: NombreDeRuta;
  singular: string;
  plural: string;
  genero: 'm' | 'f';
  titulo: string;
  base: string;
  columnas: readonly ColumnaDeRecurso[];
  campos: readonly DefinicionDeCampo[];
  activo?: string;
  porLocal?: boolean;
  reactivable?: boolean;
  permiso?: string;
  sinBaja?: boolean;
  abrirAlCrear?: boolean;
  rutaDeBaja?: NombreDeRuta;
  guardado?: string;
  baja?: { baja: string; hecho: string; efecto: string };
}

type Formato = (valor: number) => string;
const siNumero =
  (formato: Formato) =>
  (valor: unknown): string =>
    typeof valor === 'number' ? formato(valor) : 'Sin dato';
const siTiene =
  (tope: string, formato: Formato) =>
  (valor: unknown, fila: Fila): string =>
    Array.isArray(fila['sin_tope']) && fila['sin_tope'].includes(tope)
      ? 'Sin tope'
      : siNumero(formato)(valor);
export const TOPES = {
  descuento: siTiene('tope_descuento_bp', porcentaje),
  cortesia: siTiene('tope_cortesia_cent', soles),
  faltante: siTiene('tope_faltante_cent', soles),
};
const siFecha = (valor: unknown) => (typeof valor === 'string' ? fechaCorta(valor) : 'Sin dato');
const siNo = (valor: unknown) => (valor === true ? 'Sí' : 'No');

const rolesDe = (valor: unknown): string => {
  const nombres = (Array.isArray(valor) ? (valor as { rol: string }[]) : []).map(({ rol }) => rol);
  return [...new Set(nombres)].join(', ') || 'Sin rol';
};

const UNIDAD_EN_USO = { si: 'unidad_en_uso', motivo: 'Fijo: ya está en uso' };
export const DESCARGAS = [
  { valor: 'receta', nombre: 'Automática por receta' },
  { valor: 'conteo', nombre: 'Por conteo periódico' },
  { valor: 'ninguna', nombre: 'Sin descarga' },
];
const AFECTACIONES = [
  { valor: '10', nombre: 'Gravado' },
  { valor: '20', nombre: 'Exonerado' },
  { valor: '30', nombre: 'Inafecto' },
];
const TANDAS = [
  { valor: 'entrada', nombre: 'Entrada' },
  { valor: 'fondo', nombre: 'Fondo' },
  { valor: 'postre', nombre: 'Postre' },
  { valor: 'bebida', nombre: 'Bebida' },
];
export const ESTADOS_DE_COTIZACION = [
  { valor: 'borrador', nombre: 'Borrador' },
  { valor: 'enviada', nombre: 'Enviada' },
  { valor: 'confirmada', nombre: 'Confirmada' },
  { valor: 'vencida', nombre: 'Vencida' },
  { valor: 'cerrada', nombre: 'Cerrada' },
  { valor: 'cancelada', nombre: 'Cancelada' },
];
const DOCUMENTOS = [
  { valor: '1', nombre: 'DNI' },
  { valor: '6', nombre: 'RUC' },
  { valor: '4', nombre: 'Carné de extranjería' },
  { valor: '7', nombre: 'Pasaporte' },
];
export const documentoDe = ({ tipo_doc, num_doc }: Registro): string =>
  tipo_doc == null ? 'Sin dato' : `${nombreEn(DOCUMENTOS)(tipo_doc)} ${comoTexto(num_doc)}`;
const USOS_DE_IMPRESORA = [
  { valor: 'comanda', nombre: 'Comandas' },
  { valor: 'comprobante', nombre: 'Comprobantes' },
  { valor: 'ambos', nombre: 'Comandas y comprobantes' },
];
const TIPOS_DE_LOCAL = [
  { valor: 'restaurante', nombre: 'Restaurante' },
  { valor: 'mostrador', nombre: 'Mostrador' },
  { valor: 'cocina_central', nombre: 'Cocina central' },
];

export const CANALES = [
  { valor: 'salon', nombre: 'Salón' },
  { valor: 'mostrador', nombre: 'Mostrador' },
  { valor: 'para_llevar', nombre: 'Para llevar' },
  { valor: 'delivery', nombre: 'Delivery propio' },
  { valor: 'marketplace', nombre: 'Aplicaciones de delivery' },
  { valor: 'kiosco', nombre: 'Kiosco' },
  { valor: 'qr_mesa', nombre: 'Pedido desde la mesa' },
  { valor: 'whatsapp', nombre: 'WhatsApp' },
  { valor: 'web', nombre: 'Página web' },
  { valor: 'evento', nombre: 'Eventos' },
];

const CONEXIONES_DE_IMPRESORA = [
  { valor: 'red', nombre: 'Por red' },
  { valor: 'sistema', nombre: 'A la computadora del local' },
];

const ANCHOS_DE_PAPEL = [
  { valor: '80', nombre: '80 mm' },
  { valor: '58', nombre: '58 mm' },
];

const FORMAS_DE_MESA = [
  { valor: 'cuadrada', nombre: 'Cuadrada' },
  { valor: 'redonda', nombre: 'Redonda' },
  { valor: 'rectangular', nombre: 'Rectangular' },
];

const nombreEn = (opciones: readonly { valor: string; nombre: string }[]) => (valor: unknown) =>
  opciones.find((opcion) => opcion.valor === valor)?.nombre ?? (comoTexto(valor) || 'Sin dato');

export const canalDe = (valor: unknown): string =>
  valor == null ? 'Cualquier venta' : nombreEn(CANALES)(valor);

export function cuantasSeEligen({ minimo, maximo }: Registro): string {
  const hasta = Number(maximo);
  if (Number(minimo) === 0) return `Opcional, hasta ${String(hasta)}`;
  return minimo === maximo ? String(hasta) : `De ${comoTexto(minimo)} a ${String(hasta)}`;
}

const opcionesActivas = (valor: unknown): string =>
  (Array.isArray(valor) ? (valor as { nombre: string; activo: boolean }[]) : [])
    .filter(({ activo }) => activo)
    .map((opcion) => opcion.nombre)
    .join(', ') || 'Sin opciones';

const RUC = { regla: /^[12]0\d{9}$/, mensaje: 'El RUC tiene 11 cifras y empieza con 10 o 20.' };

const nombre: DefinicionDeCampo = {
  clave: 'nombre',
  etiqueta: 'Nombre',
  tipo: 'texto',
  obligatorio: true,
  maximo: 120,
};

export type NombreDeRecurso =
  | 'gruposDeOpciones'
  | 'opciones'
  | 'listasDePrecio'
  | 'productos'
  | 'categorias'
  | 'combos'
  | 'sugerencias'
  | 'areas'
  | 'impresoras'
  | 'ambientes'
  | 'mesas'
  | 'insumos'
  | 'proveedores'
  | 'cotizaciones'
  | 'zonas'
  | 'clientes'
  | 'usuarios'
  | 'roles'
  | 'locales'
  | 'cajas';

export const RECURSOS: Record<NombreDeRecurso, Recurso> = {
  productos: {
    ruta: 'productos',
    singular: 'plato',
    plural: 'platos',
    genero: 'm',
    titulo: 'nombre',
    base: '/carta/platos',
    activo: 'activo',
    reactivable: true,
    abrirAlCrear: true,
    columnas: [
      { clave: 'nombre', titulo: 'Plato' },
      { clave: 'afectacion_igv', titulo: 'IGV', formato: nombreEn(AFECTACIONES) },
      { clave: 'tanda_sugerida', titulo: 'Tanda', formato: nombreEn(TANDAS) },
    ],
    campos: [
      nombre,
      {
        clave: 'categoria_id',
        etiqueta: 'Categoría',
        tipo: 'relacion',
        recurso: 'categorias',
        obligatorio: true,
      },
      { clave: 'descripcion', etiqueta: 'Descripción', tipo: 'parrafo', maximo: 500 },
      {
        clave: 'area_preparacion_id',
        etiqueta: 'Área de preparación',
        tipo: 'relacion',
        recurso: 'areas',
        ayuda: 'A dónde llega la comanda: cocina caliente, parrilla, barra u otra.',
      },
      {
        clave: 'tanda_sugerida',
        etiqueta: 'Tanda',
        tipo: 'lista',
        opciones: TANDAS,
        mitad: true,
      },
      {
        clave: 'afectacion_igv',
        etiqueta: 'IGV',
        tipo: 'lista',
        opciones: AFECTACIONES,
        inicial: '10',
        obligatorio: true,
        mitad: true,
        ayuda: 'Si tienes dudas, consúltalo con tu contador.',
      },
      {
        clave: 'variante_de_id',
        etiqueta: 'Variante de',
        tipo: 'relacion',
        recurso: 'productos',
        sinCrear: true,
        acepta: (fila, propia) => fila['variante_de_id'] == null && fila['id'] !== propia['id'],
        ayuda: 'Para tamaños de un mismo plato, como 1/4 o entero. Elige el plato principal.',
      },
      {
        clave: 'codigo_sunat',
        etiqueta: 'Código de producto SUNAT',
        tipo: 'texto',
        maximo: 20,
      },
      { clave: 'aplica_icbper', etiqueta: 'Usa bolsa plástica (ICBPER)', tipo: 'interruptor' },
    ],
  },
  combos: {
    ruta: 'combos',
    rutaDeBaja: 'productos',
    singular: 'combo',
    plural: 'combos',
    genero: 'm',
    titulo: 'nombre',
    base: '/carta/combos',
    activo: 'activo',
    reactivable: true,
    abrirAlCrear: true,
    columnas: [
      { clave: 'nombre', titulo: 'Combo' },
      { clave: 'tanda_sugerida', titulo: 'Tanda', formato: nombreEn(TANDAS) },
    ],
    campos: [
      nombre,
      {
        clave: 'categoria_id',
        etiqueta: 'Categoría',
        tipo: 'relacion',
        recurso: 'categorias',
        obligatorio: true,
      },
      {
        clave: 'componentes',
        etiqueta: 'Platos del combo',
        tipo: 'componentes',
        obligatorio: true,
        solo: 'crear',
        ayuda: 'Permite cambios si el cliente puede elegir otro plato. El recargo puede ser cero.',
      },
      { clave: 'descripcion', etiqueta: 'Descripción', tipo: 'parrafo', maximo: 500 },
      {
        clave: 'area_preparacion_id',
        etiqueta: 'Área de preparación',
        tipo: 'relacion',
        recurso: 'areas',
        mitad: true,
        ayuda: 'Cada plato va a su propia área. Esta es para los platos que no tienen una.',
      },
      {
        clave: 'tanda_sugerida',
        etiqueta: 'Tanda',
        tipo: 'lista',
        opciones: TANDAS,
        mitad: true,
      },
    ],
  },
  sugerencias: {
    ruta: 'sugerencias',
    singular: 'sugerencia',
    plural: 'sugerencias',
    genero: 'f',
    titulo: 'plato',
    base: '/carta/sugerencias',
    activo: 'activa',
    reactivable: true,
    guardado: 'Se guardó la sugerencia.',
    columnas: [
      { clave: 'plato', titulo: 'Cuando piden' },
      { clave: 'sugerido', titulo: 'Se ofrece' },
      { clave: 'texto', titulo: 'Qué decir' },
      { clave: 'prioridad', titulo: 'Prioridad', numerica: true },
    ],
    campos: [
      {
        clave: 'producto_id',
        etiqueta: 'Cuando piden',
        tipo: 'relacion',
        recurso: 'productos',
        sinCrear: true,
        obligatorio: true,
      },
      {
        clave: 'sugerir_producto_id',
        etiqueta: 'Se ofrece',
        tipo: 'relacion',
        recurso: 'productos',
        sinCrear: true,
        obligatorio: true,
      },
      {
        clave: 'texto',
        etiqueta: 'Qué decir',
        tipo: 'texto',
        maximo: 120,
        ayuda: 'Una frase corta para quien atiende. Por ejemplo: va bien con papas.',
      },
      {
        clave: 'prioridad',
        etiqueta: 'Prioridad',
        tipo: 'entero',
        maximo: 100,
        inicial: '0',
        obligatorio: true,
        ayuda: 'Si un plato tiene varias, primero aparece la de número mayor.',
      },
    ],
  },
  categorias: {
    ruta: 'categorias',
    singular: 'categoría',
    plural: 'categorías',
    genero: 'f',
    titulo: 'nombre',
    base: '/carta/categorias',
    activo: 'activa',
    reactivable: true,
    columnas: [
      { clave: 'nombre', titulo: 'Categoría' },
      { clave: 'orden', titulo: 'Posición', numerica: true },
    ],
    campos: [
      nombre,
      {
        clave: 'orden',
        etiqueta: 'Posición en la carta',
        tipo: 'entero',
        maximo: 100000,
        inicial: '0',
        obligatorio: true,
        ayuda: 'Las categorías con número menor aparecen primero.',
      },
    ],
  },
  gruposDeOpciones: {
    ruta: 'gruposDeOpciones',
    singular: 'grupo',
    plural: 'grupos de opciones',
    genero: 'm',
    titulo: 'nombre',
    base: '/carta/opciones',
    activo: 'activo',
    reactivable: true,
    abrirAlCrear: true,
    columnas: [
      { clave: 'nombre', titulo: 'Grupo' },
      { clave: 'minimo', titulo: 'Se elige', formato: (_, fila) => cuantasSeEligen(fila) },
      { clave: 'modificadores', titulo: 'Opciones', formato: opcionesActivas },
    ],
    campos: [
      { ...nombre, ayuda: 'Por ejemplo: Término, Acompañamiento o Extras.' },
      {
        clave: 'minimo',
        etiqueta: 'Mínimo a elegir',
        tipo: 'entero',
        maximo: 50,
        inicial: '0',
        obligatorio: true,
        mitad: true,
        ayuda: 'Con 0 es opcional. Con 1 o más, el mozo tiene que elegir.',
      },
      {
        clave: 'maximo',
        etiqueta: 'Máximo a elegir',
        tipo: 'entero',
        minimo: 1,
        maximo: 50,
        inicial: '1',
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'modificadores',
        etiqueta: 'Opciones',
        tipo: 'opciones',
        obligatorio: true,
        solo: 'crear',
        ayuda: 'Deja el precio vacío si la opción no cuesta más.',
      },
    ],
  },
  opciones: {
    ruta: 'opciones',
    singular: 'opción',
    plural: 'opciones',
    genero: 'f',
    titulo: 'nombre',
    base: '/carta/opciones',
    activo: 'activo',
    reactivable: true,
    columnas: [],
    campos: [
      nombre,
      {
        clave: 'precio_cent',
        etiqueta: 'Precio adicional',
        tipo: 'decimal',
        decimales: 2,
        maximo: 100000000,
        unidad: 'soles',
        inicial: '0',
        obligatorio: true,
        ayuda: 'Se suma al precio del plato. Escribe 0 si no cuesta más.',
      },
    ],
  },
  listasDePrecio: {
    ruta: 'listasDePrecio',
    singular: 'lista de precios',
    plural: 'listas de precios',
    genero: 'f',
    titulo: 'nombre',
    base: '/carta/precios',
    sinBaja: true,
    abrirAlCrear: true,
    columnas: [
      { clave: 'nombre', titulo: 'Lista' },
      { clave: 'canal', titulo: 'Se usa en', formato: canalDe },
    ],
    campos: [
      nombre,
      {
        clave: 'canal',
        etiqueta: 'Dónde se usa',
        tipo: 'lista',
        opciones: CANALES,
        solo: 'crear',
        ayuda: 'Si no eliges, sirve para cualquier tipo de venta. Después no se cambia.',
      },
      {
        clave: 'local_id',
        etiqueta: 'Local',
        tipo: 'local',
        ninguno: 'Todos los locales',
        solo: 'crear',
        ayuda:
          'Si un plato está en varias listas, gana la más específica: local y tipo de venta, luego local, luego tipo de venta y al final la general. Después no se cambia.',
      },
    ],
  },
  insumos: {
    ruta: 'insumos',
    singular: 'insumo',
    plural: 'insumos',
    genero: 'm',
    titulo: 'nombre',
    base: '/insumos/lista',
    activo: 'activo',
    reactivable: true,
    permiso: 'receta.editar',
    columnas: [
      { clave: 'nombre', titulo: 'Insumo' },
      { clave: 'unidad_compra', titulo: 'Se compra en' },
      { clave: 'unidad_consumo', titulo: 'Se usa en' },
      { clave: 'modo_descarga', titulo: 'Descuento', formato: nombreEn(DESCARGAS) },
      { clave: 'stock_minimo_mil', titulo: 'Mínimo', numerica: true, formato: siNumero(numero) },
    ],
    campos: [
      nombre,
      {
        clave: 'unidad_compra',
        bloqueo: UNIDAD_EN_USO,
        etiqueta: 'Se compra en',
        tipo: 'texto',
        obligatorio: true,
        maximo: 20,
        mitad: true,
        ayuda: 'Por ejemplo: kg, caja o litro.',
      },
      {
        clave: 'unidad_consumo',
        bloqueo: UNIDAD_EN_USO,
        etiqueta: 'Se usa en',
        tipo: 'texto',
        obligatorio: true,
        maximo: 20,
        mitad: true,
        ayuda: 'La unidad de tus recetas. Por ejemplo: g o ml.',
      },
      {
        clave: 'factor_conversion',
        bloqueo: UNIDAD_EN_USO,
        etiqueta: 'Unidades de uso por cada unidad de compra',
        tipo: 'entero',
        minimo: 1,
        obligatorio: true,
        ayuda: 'Un kilo trae 1000 gramos: escribe 1000.',
      },
      {
        clave: 'modo_descarga',
        etiqueta: 'Cómo se descuenta',
        tipo: 'lista',
        opciones: DESCARGAS,
        obligatorio: true,
        ayuda:
          'Por receta baja con cada venta. Por conteo solo cambia con el inventario físico. Sin descarga no lleva stock.',
      },
      { clave: 'stock_minimo_mil', etiqueta: 'Stock mínimo', tipo: 'decimal', decimales: 3 },
      {
        clave: 'es_preparacion',
        bloqueo: UNIDAD_EN_USO,
        etiqueta: 'Es una preparación propia',
        tipo: 'interruptor',
        ayuda: 'Enciéndelo si lo produces en cocina, como una salsa o un marinado.',
      },
    ],
  },
  proveedores: {
    ruta: 'proveedores',
    singular: 'proveedor',
    plural: 'proveedores',
    genero: 'm',
    titulo: 'razon_social',
    base: '/compras/proveedores',
    activo: 'activo',
    reactivable: true,
    permiso: 'compra.registrar',
    columnas: [
      { clave: 'razon_social', titulo: 'Proveedor' },
      { clave: 'ruc', titulo: 'RUC' },
      { clave: 'contacto', titulo: 'Contacto' },
      { clave: 'telefono', titulo: 'Teléfono' },
      { clave: 'dias_credito', titulo: 'Días de crédito', numerica: true },
    ],
    campos: [
      {
        clave: 'razon_social',
        etiqueta: 'Razón social',
        tipo: 'texto',
        obligatorio: true,
        maximo: 200,
      },
      { clave: 'ruc', etiqueta: 'RUC', tipo: 'texto', maximo: 11, patron: RUC },
      { clave: 'contacto', etiqueta: 'Contacto', tipo: 'texto', maximo: 120, mitad: true },
      { clave: 'telefono', etiqueta: 'Teléfono', tipo: 'texto', maximo: 20, mitad: true },
      {
        clave: 'dias_credito',
        etiqueta: 'Días de crédito',
        tipo: 'entero',
        obligatorio: true,
        ayuda: 'Escribe 0 si pagas al contado.',
      },
    ],
  },
  cotizaciones: {
    ruta: 'cotizaciones',
    singular: 'cotización',
    plural: 'cotizaciones',
    genero: 'f',
    titulo: 'cliente_nombre',
    base: '/eventos/cotizaciones',
    porLocal: true,
    sinBaja: true,
    abrirAlCrear: true,
    columnas: [
      { clave: 'codigo', titulo: 'Código' },
      { clave: 'cliente_nombre', titulo: 'Para quién' },
      { clave: 'tipo_evento', titulo: 'Evento' },
      { clave: 'fecha_evento', titulo: 'Fecha', formato: siFecha },
      { clave: 'personas', titulo: 'Personas', numerica: true },
      { clave: 'total_cent', titulo: 'Total', numerica: true, formato: siNumero(soles) },
      { clave: 'estado', titulo: 'Estado', formato: nombreEn(ESTADOS_DE_COTIZACION) },
    ],
    campos: [
      {
        clave: 'cliente_nombre',
        etiqueta: 'Para quién es',
        tipo: 'texto',
        obligatorio: true,
        maximo: 200,
      },
      {
        clave: 'tipo_evento',
        etiqueta: 'Tipo de evento',
        tipo: 'texto',
        obligatorio: true,
        maximo: 80,
        mitad: true,
      },
      {
        clave: 'personas',
        etiqueta: 'Personas',
        tipo: 'entero',
        minimo: 1,
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'fecha_evento',
        etiqueta: 'Fecha del evento',
        tipo: 'fecha_hora',
        obligatorio: true,
      },
      {
        clave: 'duracion_horas',
        etiqueta: 'Duración',
        tipo: 'entero',
        minimo: 1,
        maximo: 72,
        unidad: 'horas',
        inicial: '5',
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'horas_personal_proyectadas',
        etiqueta: 'Horas de personal',
        tipo: 'entero',
        maximo: 100000,
        mitad: true,
        ayuda: 'Suma las horas de todo el equipo que atenderá el evento.',
      },
      {
        clave: 'ambiente_id',
        etiqueta: 'Ambiente',
        tipo: 'relacion',
        recurso: 'ambientes',
        sinCrear: true,
        acepta: (ambiente, propia) =>
          propia['local_id'] === undefined || ambiente['local_id'] === propia['local_id'],
      },
      {
        clave: 'vigente_hasta',
        etiqueta: 'Vigente hasta',
        tipo: 'fecha',
        obligatorio: true,
        ayuda: 'Después de ese día la cotización se marca como vencida.',
      },
    ],
  },
  clientes: {
    ruta: 'clientes',
    singular: 'cliente',
    plural: 'clientes',
    genero: 'm',
    titulo: 'nombre',
    base: '/clientes',
    sinBaja: true,
    abrirAlCrear: true,
    columnas: [
      { clave: 'nombre', titulo: 'Nombre' },
      { clave: 'num_doc', titulo: 'Documento', formato: (_valor, fila) => documentoDe(fila) },
      { clave: 'telefono', titulo: 'Teléfono' },
      { clave: 'correo', titulo: 'Correo' },
    ],
    campos: [
      { ...nombre, maximo: 200 },
      {
        clave: 'tipo_doc',
        etiqueta: 'Tipo de documento',
        tipo: 'lista',
        opciones: DOCUMENTOS,
        mitad: true,
      },
      { clave: 'num_doc', etiqueta: 'Número', tipo: 'texto', maximo: 15, mitad: true },
      { clave: 'telefono', etiqueta: 'Teléfono', tipo: 'texto', maximo: 18, mitad: true },
      { clave: 'correo', etiqueta: 'Correo', tipo: 'texto', maximo: 200, mitad: true },
    ],
  },
  usuarios: {
    ruta: 'usuarios',
    singular: 'persona',
    plural: 'personas',
    genero: 'f',
    titulo: 'nombre',
    base: '/configuracion/usuarios',
    permiso: 'usuario.gestionar',
    activo: 'activo',
    reactivable: true,
    abrirAlCrear: true,
    baja: {
      baja: 'Desactivar',
      hecho: 'desactivada',
      efecto: 'Ya no podrá entrar y se cierran sus sesiones. Su historial se conserva.',
    },
    columnas: [
      { clave: 'nombre', titulo: 'Persona' },
      { clave: 'puesto', titulo: 'Puesto' },
      { clave: 'asignaciones', titulo: 'Rol', formato: rolesDe },
      { clave: 'usuario_pos', titulo: 'Usuario de caja' },
      { clave: 'telefono', titulo: 'Teléfono' },
    ],
    campos: [
      nombre,
      { clave: 'puesto', etiqueta: 'Puesto', tipo: 'texto', maximo: 80, mitad: true },
      {
        clave: 'usuario_pos',
        etiqueta: 'Usuario de caja',
        tipo: 'texto',
        obligatorio: true,
        maximo: 40,
        mitad: true,
        ayuda: 'Con este usuario y su PIN entra en los equipos del local.',
      },
      { clave: 'documento', etiqueta: 'Documento', tipo: 'texto', maximo: 15, mitad: true },
      { clave: 'telefono', etiqueta: 'Teléfono', tipo: 'texto', maximo: 20, mitad: true },
    ],
  },
  roles: {
    ruta: 'roles',
    singular: 'rol',
    plural: 'roles',
    genero: 'm',
    titulo: 'nombre',
    base: '/configuracion/roles',
    activo: 'activo',
    abrirAlCrear: true,
    columnas: [
      { clave: 'nombre', titulo: 'Rol' },
      {
        clave: 'tope_descuento_bp',
        titulo: 'Descuento máximo',
        numerica: true,
        formato: TOPES.descuento,
      },
      {
        clave: 'tope_cortesia_cent',
        titulo: 'Cortesía máxima',
        numerica: true,
        formato: TOPES.cortesia,
      },
      {
        clave: 'tope_faltante_cent',
        titulo: 'Faltante máximo',
        numerica: true,
        formato: TOPES.faltante,
      },
    ],
    campos: [
      {
        clave: 'copiar_de',
        etiqueta: 'Copiar permisos de',
        tipo: 'relacion',
        recurso: 'roles',
        sinCrear: true,
        obligatorio: true,
        solo: 'crear',
        ayuda: 'Empieza con los permisos y topes de ese rol. Después los ajustas.',
      },
      { ...nombre, bloqueo: { si: 'de_fabrica', motivo: 'Fijo en los roles de fábrica' } },
      {
        clave: 'tope_descuento_bp',
        etiqueta: 'Descuento máximo sin autorización',
        tipo: 'decimal',
        decimales: 2,
        maximo: 10000,
        unidad: '%',
        obligatorio: true,
        solo: 'editar',
      },
      {
        clave: 'tope_cortesia_cent',
        etiqueta: 'Cortesía máxima sin autorización',
        tipo: 'decimal',
        decimales: 2,
        maximo: 100000000,
        unidad: 'soles',
        obligatorio: true,
        solo: 'editar',
      },
      {
        clave: 'tope_faltante_cent',
        etiqueta: 'Faltante de caja sin autorización',
        tipo: 'decimal',
        decimales: 2,
        maximo: 100000000,
        unidad: 'soles',
        obligatorio: true,
        solo: 'editar',
      },
      {
        clave: 'pide_pin',
        etiqueta: 'Pedir PIN para entrar a la caja',
        tipo: 'interruptor',
        solo: 'editar',
        ayuda:
          'Si lo apagas, entran solo con su usuario. Autorizar en el equipo de otra persona siempre pide PIN.',
      },
      {
        clave: 'autoriza_lo_propio',
        etiqueta: 'Puede autorizarse por su cuenta',
        tipo: 'interruptor',
        solo: 'editar',
        ayuda:
          'Si lo apagas, otra persona con ese permiso debe aprobar lo que pida. En cada persona puedes hacer una excepción.',
      },
    ],
  },
  locales: {
    ruta: 'locales',
    singular: 'local',
    plural: 'locales',
    genero: 'm',
    titulo: 'nombre',
    base: '/configuracion/locales',
    activo: 'activo',
    reactivable: true,
    columnas: [
      { clave: 'nombre', titulo: 'Local' },
      { clave: 'tipo', titulo: 'Tipo', formato: nombreEn(TIPOS_DE_LOCAL) },
      { clave: 'direccion', titulo: 'Dirección' },
      { clave: 'codigo_sunat', titulo: 'Código SUNAT' },
      { clave: 'hora_corte', titulo: 'Hora de corte' },
    ],
    campos: [
      nombre,
      {
        clave: 'tipo',
        etiqueta: 'Tipo',
        tipo: 'lista',
        opciones: TIPOS_DE_LOCAL,
        obligatorio: true,
      },
      { clave: 'direccion', etiqueta: 'Dirección', tipo: 'texto', obligatorio: true, maximo: 200 },
      {
        clave: 'ubigeo',
        etiqueta: 'Ubigeo',
        tipo: 'texto',
        maximo: 6,
        mitad: true,
        patron: { regla: /^\d{6}$/, mensaje: 'El ubigeo tiene 6 cifras.' },
      },
      {
        clave: 'codigo_sunat',
        inicial: '0000',
        etiqueta: 'Código SUNAT',
        tipo: 'texto',
        obligatorio: true,
        maximo: 4,
        mitad: true,
        patron: { regla: /^\d{4}$/, mensaje: 'El código tiene 4 cifras.' },
        ayuda: 'Código del establecimiento anexo. La sede principal usa 0000.',
      },
      {
        clave: 'hora_corte',
        inicial: '05:00',
        etiqueta: 'Hora de corte del día',
        tipo: 'lista',
        opciones: HORAS_DEL_DIA,
        obligatorio: true,
        ayuda: 'Lo vendido antes de esta hora cuenta para el día anterior. De fábrica: 05:00.',
      },
    ],
  },
  areas: {
    ruta: 'areas',
    singular: 'área de preparación',
    plural: 'áreas de preparación',
    genero: 'f',
    titulo: 'nombre',
    base: '/configuracion/cocina/areas',
    activo: 'activa',
    reactivable: true,
    porLocal: true,
    columnas: [
      { clave: 'nombre', titulo: 'Área' },
      { clave: 'umbral_alerta_seg', titulo: 'Alerta en segundos', numerica: true },
      { clave: 'umbral_critico_seg', titulo: 'Crítico en segundos', numerica: true },
      { clave: 'usa_pantalla', titulo: 'Usa pantalla', formato: siNo },
    ],
    campos: [
      nombre,
      {
        clave: 'umbral_alerta_seg',
        etiqueta: 'Avisar a los',
        tipo: 'entero',
        inicial: '600',
        maximo: 86400,
        minimo: 1,
        unidad: 'segundos',
        obligatorio: true,
        mitad: true,
        ayuda: 'De fábrica: 600 segundos, que son 10 minutos.',
      },
      {
        clave: 'umbral_critico_seg',
        etiqueta: 'Marcar crítico a los',
        tipo: 'entero',
        inicial: '1200',
        maximo: 86400,
        minimo: 1,
        unidad: 'segundos',
        obligatorio: true,
        mitad: true,
        ayuda: 'De fábrica: 1200 segundos, que son 20 minutos.',
      },
      { clave: 'usa_pantalla', etiqueta: 'Usa pantalla de cocina', tipo: 'interruptor' },
    ],
  },
  impresoras: {
    ruta: 'impresoras',
    singular: 'impresora',
    plural: 'impresoras',
    genero: 'f',
    titulo: 'nombre',
    base: '/configuracion/cocina/impresoras',
    activo: 'activa',
    reactivable: true,
    porLocal: true,
    columnas: [
      { clave: 'nombre', titulo: 'Impresora' },
      { clave: 'conexion', titulo: 'Conexión', formato: nombreEn(CONEXIONES_DE_IMPRESORA) },
      { clave: 'uso', titulo: 'Imprime', formato: nombreEn(USOS_DE_IMPRESORA) },
      { clave: 'ancho_mm', titulo: 'Papel en mm', numerica: true },
    ],
    campos: [
      nombre,
      {
        clave: 'conexion',
        etiqueta: 'Conectada',
        tipo: 'lista',
        opciones: CONEXIONES_DE_IMPRESORA,
        inicial: 'red',
        obligatorio: true,
      },
      {
        clave: 'nombre_sistema',
        etiqueta: 'Nombre en la computadora',
        tipo: 'texto',
        maximo: 260,
        ayuda: 'Solo si está conectada a la computadora. Cópialo de Programa del local.',
      },
      {
        clave: 'ip',
        etiqueta: 'Dirección IP',
        tipo: 'texto',
        maximo: 45,
        mitad: true,
        ayuda: 'Solo si está conectada por red.',
      },
      {
        clave: 'puerto',
        inicial: '9100',
        etiqueta: 'Puerto',
        tipo: 'entero',
        minimo: 1,
        maximo: 65535,
        obligatorio: true,
        mitad: true,
        ayuda: 'Casi todas las impresoras usan 9100.',
      },
      {
        clave: 'ancho_mm',
        etiqueta: 'Ancho del papel',
        tipo: 'lista',
        opciones: ANCHOS_DE_PAPEL,
        numerica: true,
        inicial: '80',
        obligatorio: true,
      },
      {
        clave: 'uso',
        etiqueta: 'Qué imprime',
        tipo: 'lista',
        opciones: USOS_DE_IMPRESORA,
        obligatorio: true,
      },
      { clave: 'area_preparacion_id', etiqueta: 'Área', tipo: 'relacion', recurso: 'areas' },
      { clave: 'abre_cajon', etiqueta: 'Abre el cajón de dinero', tipo: 'interruptor' },
    ],
  },
  cajas: {
    ruta: 'cajas',
    singular: 'caja',
    plural: 'cajas',
    genero: 'f',
    titulo: 'nombre',
    base: '/configuracion/cajas',
    activo: 'activa',
    reactivable: true,
    porLocal: true,
    columnas: [{ clave: 'nombre', titulo: 'Caja' }],
    campos: [nombre],
  },
  zonas: {
    ruta: 'zonasDeReparto',
    singular: 'zona',
    plural: 'zonas',
    genero: 'f',
    titulo: 'nombre',
    base: '/configuracion/zonas-reparto',
    activo: 'activa',
    reactivable: true,
    porLocal: true,
    columnas: [
      { clave: 'nombre', titulo: 'Zona' },
      { clave: 'costo_cent', titulo: 'Tarifa', numerica: true, formato: siNumero(soles) },
    ],
    campos: [
      {
        clave: 'nombre',
        etiqueta: 'Nombre',
        tipo: 'texto',
        obligatorio: true,
        maximo: 80,
      },
      {
        clave: 'costo_cent',
        etiqueta: 'Tarifa de envío',
        tipo: 'decimal',
        decimales: 2,
        maximo: 1000000,
        unidad: 'soles',
        obligatorio: true,
      },
    ],
  },
  ambientes: {
    ruta: 'ambientes',
    singular: 'ambiente',
    plural: 'ambientes',
    genero: 'm',
    titulo: 'nombre',
    base: '/configuracion/salon/ambientes',
    activo: 'activo',
    reactivable: true,
    porLocal: true,
    columnas: [{ clave: 'nombre', titulo: 'Ambiente' }],
    campos: [
      nombre,
      {
        clave: 'caja_id',
        etiqueta: 'Caja que cobra sus mesas',
        tipo: 'relacion',
        recurso: 'cajas',
        obligatorio: true,
      },
    ],
  },
  mesas: {
    ruta: 'mesas',
    singular: 'mesa',
    plural: 'mesas',
    genero: 'f',
    titulo: 'numero',
    base: '/configuracion/salon/mesas',
    activo: 'activa',
    reactivable: true,
    porLocal: true,
    columnas: [
      { clave: 'numero', titulo: 'Mesa' },
      { clave: 'ambiente', titulo: 'Ambiente' },
      { clave: 'capacidad', titulo: 'Personas', numerica: true },
      { clave: 'forma', titulo: 'Forma', formato: nombreEn(FORMAS_DE_MESA) },
    ],
    campos: [
      {
        clave: 'numero',
        etiqueta: 'Número',
        tipo: 'entero',
        minimo: 1,
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'capacidad',
        etiqueta: 'Personas',
        tipo: 'entero',
        minimo: 1,
        obligatorio: true,
        mitad: true,
      },
      {
        clave: 'ambiente_id',
        etiqueta: 'Ambiente',
        tipo: 'relacion',
        recurso: 'ambientes',
        obligatorio: true,
      },
      {
        clave: 'forma',
        etiqueta: 'Forma',
        tipo: 'lista',
        opciones: FORMAS_DE_MESA,
        obligatorio: true,
      },
    ],
  },
};

export const textoDe = (columna: ColumnaDeRecurso, fila: Fila): string => {
  const valor = fila[columna.clave];
  return columna.formato ? columna.formato(valor, fila) : comoTexto(valor) || 'Sin dato';
};

export const nombreDe = (recurso: Recurso, fila: Registro): string =>
  comoTexto(fila[recurso.titulo]) || `${recurso.singular} sin nombre`;

export const nuevo = ({ genero, singular }: Recurso): string =>
  `${genero === 'f' ? 'Nueva' : 'Nuevo'} ${singular}`;

export const palabrasDe = ({ baja, genero }: Recurso) =>
  baja ?? {
    baja: 'Archivar',
    hecho: genero === 'f' ? 'archivada' : 'archivado',
    efecto: 'Dejará de aparecer para elegirse. Su historial se conserva.',
  };

export const estaArchivado = ({ activo }: Recurso, fila: Registro): boolean =>
  fila['archivado_en'] != null || (activo !== undefined && fila[activo] === false);
