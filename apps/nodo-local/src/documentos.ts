import { ErrorDelNodo } from './errores.ts';
import { ABRIR_CAJON, Papel } from './escpos.ts';
import type {
  Comanda,
  Comprobante,
  Configuracion,
  Importe,
  Impresora,
  Objeto,
  Precuenta,
  Renglon,
  TipoDeTrabajo,
} from './tipos.ts';
import { Lector } from './validar.ts';

const TITULOS = { '01': 'Factura electrónica', '03': 'Boleta de venta electrónica' } as const;
const DIGITOS_DEL_NUMERO = 8;
const CENTIMOS = 100;
const UNIDAD = 1000;
const LARGO_DEL_QR = 700;

export const soles = (cent: number): string => {
  const entero = Math.trunc(Math.abs(cent) / CENTIMOS);
  const resto = String(Math.abs(cent) % CENTIMOS).padStart(2, '0');
  return `${cent < 0 ? '-' : ''}${String(entero).replace(/\B(?=(\d{3})+$)/g, ',')}.${resto}`;
};
export const cantidad = (mil: number): string => {
  const resto = String(mil % UNIDAD)
    .padStart(3, '0')
    .replace(/0+$/, '');
  return String(Math.trunc(mil / UNIDAD)) + (resto === '' ? '' : `.${resto}`);
};
const enLaZona = (hora: string, timeZone: string, opciones: Intl.DateTimeFormatOptions): string =>
  new Intl.DateTimeFormat('es-PE', { timeZone, hourCycle: 'h23', ...opciones }).format(
    new Date(hora),
  );
const soloHora = (hora: string, zona: string): string =>
  enLaZona(hora, zona, { hour: '2-digit', minute: '2-digit' });
const fechaYHora = (hora: string, zona: string): string =>
  `${enLaZona(hora, zona, { day: '2-digit', month: '2-digit', year: 'numeric' })} ${soloHora(hora, zona)}`;

function papelDeComanda(papel: Papel, comanda: Comanda, area: string, zona: string): void {
  papel.texto(area, { centrado: true, negrita: true });
  if (comanda.es_anulacion)
    papel.texto('ANULACIÓN', { tamano: 'grande', centrado: true, negrita: true });
  else if (comanda.es_anadido)
    papel.texto('AÑADIDO', { tamano: 'grande', centrado: true, negrita: true });
  papel.texto(comanda.mesa_texto, { tamano: 'grande', centrado: true, negrita: true });
  papel.columna(comanda.mozo, soloHora(comanda.enviada_en, zona), { tamano: 'alto' });
  papel.texto(`Tanda ${String(comanda.tanda)}`).separador();
  for (const { cantidad_mil, texto, modificadores } of comanda.items) {
    papel.texto(`${cantidad(cantidad_mil)} ${texto}`, { tamano: 'grande', negrita: true });
    for (const modificador of modificadores)
      papel.texto(modificador, { tamano: 'alto', sangria: 3 });
  }
  papel.separador();
}

function renglones(papel: Papel, lineas: Renglon[]): void {
  for (const { cantidad_mil, texto, detalle, importe_cent } of lineas) {
    papel.columna(`${cantidad(cantidad_mil)} ${texto}`, soles(importe_cent));
    for (const otro of detalle) papel.texto(otro, { sangria: 3 });
  }
  papel.separador();
}
const importes = (papel: Papel, lista: Importe[]): void => {
  for (const { texto, importe_cent } of lista) papel.columna(texto, soles(importe_cent));
};
function encabezar(papel: Papel, [primero, ...resto]: string[]): void {
  if (primero !== undefined)
    papel.texto(primero, { tamano: 'alto', centrado: true, negrita: true });
  for (const texto of resto) papel.texto(texto, { centrado: true });
  papel.separador();
}
const total = (papel: Papel, cent: number) =>
  papel.columna('Total S/', soles(cent), { tamano: 'alto', negrita: true });
const pie = (papel: Papel, textos: string[]): void => {
  for (const texto of textos) papel.texto(texto, { centrado: true });
};

function papelDePrecuenta(papel: Papel, precuenta: Precuenta, zona: string): void {
  encabezar(papel, precuenta.encabezado);
  papel.texto('Precuenta', { centrado: true, negrita: true });
  papel
    .columna(precuenta.cuenta, fechaYHora(precuenta.hora, zona))
    .texto(`Atendió: ${precuenta.atendio}`)
    .separador();
  renglones(papel, precuenta.lineas);
  importes(papel, precuenta.subtotales);
  total(papel, precuenta.total_cent).salto();
  papel.texto('No es un comprobante de pago', { centrado: true });
  pie(papel, precuenta.pie);
}

function papelDeComprobante(papel: Papel, comprobante: Comprobante, zona: string): void {
  encabezar(papel, comprobante.encabezado);
  papel.texto(TITULOS[comprobante.tipo], { centrado: true, negrita: true });
  papel.texto(
    `${comprobante.serie}-${String(comprobante.correlativo).padStart(DIGITOS_DEL_NUMERO, '0')}`,
    { tamano: 'alto', centrado: true, negrita: true },
  );
  papel.texto(`Fecha: ${fechaYHora(comprobante.emitido_en, zona)}`);
  if (comprobante.cliente !== null) {
    const { documento, nombre, direccion } = comprobante.cliente;
    for (const texto of [documento, nombre, direccion]) if (texto !== null) papel.texto(texto);
  }
  papel.separador();
  renglones(papel, comprobante.lineas);
  importes(papel, comprobante.subtotales);
  total(papel, comprobante.total_cent);
  if (comprobante.en_letras !== null) papel.texto(comprobante.en_letras);
  if (comprobante.pagos.length > 0) {
    papel.separador();
    importes(papel, comprobante.pagos);
  }
  papel.salto();
  if (comprobante.qr !== null) papel.qr(comprobante.qr);
  if (comprobante.valor_resumen !== null)
    papel.texto(`Valor resumen: ${comprobante.valor_resumen}`, { centrado: true });
  pie(papel, comprobante.pie);
}

const leerRenglones = (lector: Lector): Renglon[] =>
  lector.lista(
    'lineas',
    (una) => ({
      cantidad_mil: una.entero('cantidad_mil', 1),
      texto: una.texto('texto', 300),
      detalle: una.textos('detalle', 30),
      importe_cent: una.entero('importe_cent', Number.MIN_SAFE_INTEGER),
    }),
    1,
  );
const leerImportes = (lector: Lector, campo: string): Importe[] =>
  lector.lista(
    campo,
    (uno) => ({
      texto: uno.texto('texto', 60),
      importe_cent: uno.entero('importe_cent', Number.MIN_SAFE_INTEGER),
    }),
    0,
    20,
  );

export const leerPrecuenta = (lector: Lector): Precuenta => ({
  encabezado: lector.textos('encabezado'),
  cuenta: lector.texto('cuenta', 20),
  atendio: lector.texto('atendio', 80),
  hora: lector.hora('hora'),
  lineas: leerRenglones(lector),
  subtotales: leerImportes(lector, 'subtotales'),
  total_cent: lector.entero('total_cent'),
  pie: lector.textos('pie'),
});

export const leerComprobante = (lector: Lector): Comprobante => ({
  encabezado: lector.textos('encabezado'),
  tipo: lector.uno('tipo', ['01', '03']),
  serie: lector.texto('serie', 4, 4),
  correlativo: lector.entero('correlativo', 1, 99_999_999),
  emitido_en: lector.hora('emitido_en'),
  cliente: lector.opcional('cliente', (campo) => {
    const cliente = lector.dentro(campo);
    return {
      documento: cliente.texto('documento', 60),
      nombre: cliente.texto('nombre', 200),
      direccion: cliente.opcional('direccion', (otro) => cliente.texto(otro, 200)),
    };
  }),
  lineas: leerRenglones(lector),
  subtotales: leerImportes(lector, 'subtotales'),
  total_cent: lector.entero('total_cent'),
  en_letras: lector.opcional('en_letras', (campo) => lector.texto(campo, 300)),
  pagos: leerImportes(lector, 'pagos'),
  qr: lector.opcional('qr', (campo) => lector.texto(campo, LARGO_DEL_QR)),
  valor_resumen: lector.opcional('valor_resumen', (campo) => lector.texto(campo, 100)),
  pie: lector.textos('pie'),
});

export function bytesDe(
  tipo: TipoDeTrabajo,
  contenido: Objeto,
  impresora: Impresora,
  configuracion: Configuracion,
): Buffer {
  if (tipo === 'abrir_cajon') return ABRIR_CAJON;
  const papel = new Papel(impresora.ancho_mm);
  const zona = configuracion.zona_horaria;
  if (tipo === 'comanda') {
    const comanda = contenido['comanda'] as Comanda;
    const area = configuracion.areas.find(({ id }) => id === comanda.area_preparacion_id);
    papelDeComanda(papel, comanda, area?.nombre ?? 'Cocina', zona);
  } else if (tipo === 'precuenta')
    papelDePrecuenta(papel, contenido['documento'] as Precuenta, zona);
  else if (tipo === 'comprobante')
    papelDeComprobante(papel, contenido['documento'] as Comprobante, zona);
  else {
    papel.texto('Prueba de impresión', { tamano: 'alto', centrado: true, negrita: true });
    papel
      .texto(impresora.nombre, { tamano: 'grande', centrado: true })
      .texto(fechaYHora(new Date().toISOString(), zona), { centrado: true });
    papel
      .separador()
      .texto('áéíóú ñ Ñ ¿? ¡!')
      .texto('1234567890'.repeat(5).slice(0, papel.columnas))
      .separador();
  }
  if (contenido['abrir_cajon'] === true && impresora.abre_cajon) papel.cajon();
  return papel.cortar();
}

export function exigirFirma(
  { valor_resumen }: Comprobante,
  { comprobante_sin_firma }: Configuracion,
): void {
  if (valor_resumen === null && comprobante_sin_firma === 'bloqueado')
    throw new ErrorDelNodo('comprobante_sin_firma');
}
