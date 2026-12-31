import { BookType, FileText, Globe, MessageSquareText, Palette, Scale, Stamp } from 'lucide-react';
import type { EntradaDelIndice } from '../estructura/ConIndice';
import { SeccionDeCampos, type Seccion } from '../formulario/SeccionDeCampos';
import { LETRAS, MARCA_DE_FABRICA } from '../marca/marca';
import { RevisionDeColores } from './RevisionDeColores';
import { VistaPrevia } from './VistaPrevia';

const definir = (seccion: Omit<Seccion, 'ruta'>): Seccion => ({
  ...seccion,
  ruta: 'personalizacion',
});

const MARCA = definir({
  id: 'marca',
  titulo: 'Nombre y logo',
  explica: 'Se usan en el panel, el portal, los correos y los documentos.',
  fabrica: {
    nombre: MARCA_DE_FABRICA.nombre,
    logo_claro: MARCA_DE_FABRICA.logoClaro,
    logo_oscuro: MARCA_DE_FABRICA.logoOscuro,
    favicon: MARCA_DE_FABRICA.favicon,
    letra: MARCA_DE_FABRICA.letra,
  },
  campos: [
    { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true, maximo: 60 },
    { clave: 'logo_claro', etiqueta: 'Logo para fondo claro', tipo: 'imagen', obligatorio: true },
    { clave: 'logo_oscuro', etiqueta: 'Logo para fondo oscuro', tipo: 'imagen', obligatorio: true },
    { clave: 'favicon', etiqueta: 'Icono de la pestaña', tipo: 'imagen', obligatorio: true },
    {
      clave: 'letra',
      etiqueta: 'Tipo de letra',
      tipo: 'lista',
      obligatorio: true,
      opciones: Object.entries(LETRAS).map(([valor, { nombre }]) => ({ valor, nombre })),
    },
  ],
  extra: (borrador) => <VistaPrevia borrador={borrador} inicial="panel" />,
});

const COLORES = definir({
  id: 'colores',
  titulo: 'Colores',
  explica:
    'El verde, el ámbar y el rojo de los estados no cambian. En el tema oscuro tus colores se ajustan solos.',
  fabrica: { ...MARCA_DE_FABRICA.colores },
  campos: [
    {
      clave: 'principal',
      etiqueta: 'Color principal',
      tipo: 'color',
      obligatorio: true,
      ayuda: 'Botones, menú activo, correos y documentos.',
    },
    {
      clave: 'acento',
      etiqueta: 'Color de acento',
      tipo: 'color',
      obligatorio: true,
      ayuda: 'Enlaces, iconos e insignias.',
    },
    {
      clave: 'menu',
      etiqueta: 'Color del menú',
      tipo: 'color',
      obligatorio: true,
      ayuda: 'Fondo del menú lateral.',
    },
  ],
  extra: (borrador, cambiar) => (
    <>
      <RevisionDeColores borrador={borrador} cambiar={cambiar} />
      <VistaPrevia borrador={borrador} inicial="panel" />
    </>
  ),
});

const PORTAL = definir({
  id: 'portal',
  titulo: 'Sitio y portal',
  explica: 'Textos e imágenes que ve el público cuando entra a tu carta o reserva una mesa.',
  campos: [
    { clave: 'titulo', etiqueta: 'Título de bienvenida', tipo: 'texto', maximo: 80 },
    { clave: 'texto', etiqueta: 'Texto de bienvenida', tipo: 'parrafo', maximo: 400 },
    { clave: 'horario', etiqueta: 'Horario de atención', tipo: 'texto', maximo: 160 },
  ],
});

const LEGALES = definir({
  id: 'legales',
  titulo: 'Textos legales',
  explica: 'Se publican en tu portal. Pide a tu abogado que los revise.',
  campos: [
    { clave: 'terminos', etiqueta: 'Términos y condiciones', tipo: 'parrafo', maximo: 20000 },
    { clave: 'privacidad', etiqueta: 'Política de privacidad', tipo: 'parrafo', maximo: 20000 },
    {
      clave: 'cambios',
      etiqueta: 'Política de cancelación de reservas y eventos',
      tipo: 'parrafo',
      maximo: 5000,
    },
  ],
});

const MENSAJES = definir({
  id: 'mensajes',
  titulo: 'Mensajes',
  explica: 'Acompañan lo que envías por WhatsApp o correo.',
  campos: [
    {
      clave: 'mensaje_comprobante',
      etiqueta: 'Al enviar un comprobante',
      tipo: 'parrafo',
      maximo: 500,
    },
    {
      clave: 'mensaje_reserva',
      etiqueta: 'Al confirmar una reserva',
      tipo: 'parrafo',
      maximo: 500,
    },
    {
      clave: 'mensaje_cotizacion',
      etiqueta: 'Al enviar una cotización',
      tipo: 'parrafo',
      maximo: 500,
    },
    { clave: 'firma_correo', etiqueta: 'Firma', tipo: 'texto', maximo: 160 },
  ],
  extra: (borrador) => <VistaPrevia borrador={borrador} inicial="correo" />,
});

const DOCUMENTOS = definir({
  id: 'documentos',
  titulo: 'Documentos y códigos',
  explica:
    'Un prefijo nuevo solo se usa en registros nuevos. Las series de los comprobantes no se cambian aquí.',
  fabrica: { prefijo_cotizacion: 'COT' },
  campos: [
    {
      clave: 'prefijo_cotizacion',
      etiqueta: 'Prefijo de las cotizaciones',
      tipo: 'texto',
      obligatorio: true,
      maximo: 5,
      patron: { regla: /^[A-Z]{2,5}$/, mensaje: 'Usa de 2 a 5 letras mayúsculas, sin tildes.' },
    },
    { clave: 'pie_documento', etiqueta: 'Pie de los documentos', tipo: 'parrafo', maximo: 300 },
  ],
  extra: (borrador) => <VistaPrevia borrador={borrador} inicial="documento" />,
});

const VOCABULARIO = definir({
  id: 'vocabulario',
  titulo: 'Vocabulario',
  explica: 'Cambia los textos del panel y las guías. Los nombres del menú no cambian.',
  fabrica: { trato: MARCA_DE_FABRICA.trato },
  campos: [
    {
      clave: 'trato',
      etiqueta: 'Cómo llamas a quien te visita',
      tipo: 'lista',
      obligatorio: true,
      opciones: [
        { valor: 'cliente', nombre: 'Cliente' },
        { valor: 'comensal', nombre: 'Comensal' },
      ],
    },
  ],
  extra: (borrador) => <VistaPrevia borrador={borrador} inicial="panel" />,
});

const entrada = (
  seccion: Seccion,
  grupo: string,
  icono: EntradaDelIndice['icono'],
): EntradaDelIndice => ({
  id: seccion.id,
  grupo,
  nombre: seccion.titulo,
  icono,
  contenido: <SeccionDeCampos seccion={seccion} />,
});

export const SECCIONES: readonly EntradaDelIndice[] = [
  entrada(MARCA, 'Marca', Stamp),
  entrada(COLORES, 'Marca', Palette),
  entrada(PORTAL, 'Público', Globe),
  entrada(LEGALES, 'Público', Scale),
  entrada(MENSAJES, 'Comunicación', MessageSquareText),
  entrada(DOCUMENTOS, 'Comunicación', FileText),
  entrada(VOCABULARIO, 'Comunicación', BookType),
];
