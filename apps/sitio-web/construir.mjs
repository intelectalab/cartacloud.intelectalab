import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import { dibujar, faltaConfirmar } from './dist/servidor/servidor.js';

const DESTINO = `${import.meta.dirname}/dist/publico`;
const DIRECCION = process.env.SITIO_URL ?? 'https://cartacloud.com';
const ORIGEN = process.env.SITIO_API;
const ES_PUBLICO = process.env.SITIO_PUBLICO === '1';

async function pedir(ruta) {
  const respuesta = await fetch(`${ORIGEN}/v1/${ruta}`);
  if (!respuesta.ok) throw new Error(`${ruta} respondió ${respuesta.status}`);
  return respuesta.json();
}

function desdeElArchivo() {
  const archivo = `${import.meta.dirname}/../api/database/sitio/contenido-inicial.json`;
  const documentos = JSON.parse(readFileSync(archivo, 'utf8'));
  const deTipo = (tipo) => documentos.filter((documento) => documento.tipo === tipo);
  return {
    ajustes: deTipo('ajustes')[0]?.contenido ?? null,
    paginas: deTipo('pagina'),
    articulos: deTipo('articulo'),
  };
}

async function desdeLaApi() {
  const datos = await pedir('sitio');
  datos.articulos = await Promise.all(
    datos.articulos.map(({ ruta }) => pedir(`sitio/articulos${ruta}`)),
  );
  return datos;
}

const escapar = (texto) =>
  String(texto).replace(/[&<>"]/g, (letra) => `&#${String(letra.codePointAt(0))};`);

const datos = ORIGEN === undefined ? desdeElArchivo() : await desdeLaApi();
const falta = faltaConfirmar(datos.ajustes);

if (ES_PUBLICO && (ORIGEN === undefined || falta.length > 0)) {
  console.error(
    ORIGEN === undefined
      ? 'No se puede publicar sin SITIO_API: el sitio debe salir de lo guardado en el panel.'
      : `No se puede publicar todavía. Falta confirmar ${falta.join(', ')}.`,
  );
  process.exit(1);
}

const plantilla = readFileSync(`${DESTINO}/index.html`, 'utf8');
const rutas = [
  ...datos.paginas.map(({ ruta }) => ruta),
  ...datos.articulos.map(({ ruta }) => `/blog${ruta}`),
];

function escribir(archivo, ruta, datosDeLaPagina) {
  const { titulo, descripcion, cuerpo } = dibujar(datosDeLaPagina, ruta);
  const cabeza = [
    `<title>${escapar(titulo)}</title>`,
    `<meta name="description" content="${escapar(descripcion)}" />`,
    `<meta property="og:title" content="${escapar(titulo)}" />`,
    `<meta property="og:description" content="${escapar(descripcion)}" />`,
    '<meta property="og:locale" content="es_PE" />',
    `<link rel="canonical" href="${DIRECCION}${ruta}" />`,
    ...(ES_PUBLICO ? [] : ['<meta name="robots" content="noindex, nofollow" />']),
  ].join('\n    ');
  const contenido = JSON.stringify(datosDeLaPagina).replaceAll('<', '\\u003c');
  const pagina = plantilla
    .replace(/<!--cabeza-->[\s\S]*<!--fin-cabeza-->/, () => cabeza)
    .replace(
      '<div id="raiz"></div>',
      () =>
        `<div id="raiz">${cuerpo}</div>\n    <script id="contenido-inicial" type="application/json">${contenido}</script>`,
    );
  mkdirSync(dirname(`${DESTINO}/${archivo}`), { recursive: true });
  writeFileSync(`${DESTINO}/${archivo}`, pagina);
}

const soloCon = (ruta) => ({
  ...datos,
  articulos: datos.articulos.map((articulo) =>
    `/blog${articulo.ruta}` === ruta
      ? articulo
      : { ...articulo, contenido: { ...articulo.contenido, secciones: undefined } },
  ),
});

writeFileSync(
  `${DESTINO}/vista-previa.html`,
  plantilla.replace('</head>', '  <meta name="robots" content="noindex, nofollow" />\n  </head>'),
);
for (const ruta of rutas) {
  escribir(ruta === '/' ? 'index.html' : `${ruta.slice(1)}.html`, ruta, soloCon(ruta));
}
escribir('404.html', '/no-encontrada', soloCon(null));
writeFileSync(
  `${DESTINO}/robots.txt`,
  ES_PUBLICO
    ? `User-agent: *\nAllow: /\nSitemap: ${DIRECCION}/sitemap.xml\n`
    : 'User-agent: *\nDisallow: /\n',
);
writeFileSync(
  `${DESTINO}/sitemap.xml`,
  `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${rutas
    .map((ruta) => `<url><loc>${escapar(DIRECCION + ruta)}</loc></url>`)
    .join('')}</urlset>\n`,
);
rmSync(`${import.meta.dirname}/dist/servidor`, { recursive: true });
console.log(
  `${String(rutas.length)} páginas. ${ES_PUBLICO ? 'Listo para publicar.' : 'Oculto para los buscadores.'}`,
);
