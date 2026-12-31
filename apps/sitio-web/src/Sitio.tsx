import type { DatosDelSitio, Publicacion } from '@cartacloud/contenido-sitio';
import { ArrowLeft } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, useLocation } from 'react-router';
import { Secciones, TarjetaDeArticulo } from './bloques/Bloques';
import { ContextoDelSitio, traerArticulo, type Carga } from './datos';
import { Cabecera, Colores, PanelDeDemo, Pie } from './Marco';
import { hay } from './util';

const BLOG = '/blog/';
const RELACIONADOS = 3;

function NoEncontrada() {
  return (
    <section className="ancho mensaje">
      <h1>Esta página no está en la carta</h1>
      <p>Puede que haya cambiado de lugar.</p>
      <Link className="boton boton-fuerte" to="/">
        Ir al inicio
      </Link>
    </section>
  );
}

function Articulo({ resumen, datos }: { resumen: Publicacion; datos: DatosDelSitio }) {
  const [traido, setTraido] = useState<Publicacion | null>(null);
  const [falla, setFalla] = useState(false);
  const completo = resumen.contenido.secciones ? resumen : traido;
  const falta = completo === null;
  useEffect(() => {
    if (!falta) return;
    let vigente = true;
    traerArticulo(resumen.ruta).then(
      (articulo) => {
        if (vigente) setTraido(articulo);
      },
      () => {
        if (vigente) setFalla(true);
      },
    );
    return () => {
      vigente = false;
    };
  }, [falta, resumen.ruta]);
  const { categoria, minutos, imagen } = resumen.contenido;
  return (
    <>
      <article>
        <header className="ancho lectura articulo-cabeza">
          <Link to="/blog">
            <ArrowLeft size={17} aria-hidden />
            Blog
          </Link>
          <h1>{resumen.titulo}</h1>
          <p>
            {[categoria, minutos ? `${String(minutos)} minutos de lectura` : null]
              .filter(hay)
              .join(', ')}
          </p>
          {hay(imagen) && <img src={imagen} alt="" />}
        </header>
        <Secciones secciones={completo?.contenido.secciones} />
        {falla && (
          <p className="ancho lectura" role="alert">
            No pudimos cargar el artículo. Vuelve a cargar la página.
          </p>
        )}
      </article>
      <section className="ancho">
        <header className="titulo">
          <h2>Sigue leyendo</h2>
        </header>
        <ul className="articulos">
          {datos.articulos
            .filter(({ ruta }) => ruta !== resumen.ruta)
            .slice(0, RELACIONADOS)
            .map((articulo) => (
              <TarjetaDeArticulo key={articulo.ruta} articulo={articulo} />
            ))}
        </ul>
      </section>
    </>
  );
}

const sinBarraFinal = (ruta: string) => (ruta.length > 1 ? ruta.replace(/\/+$/, '') : ruta);

export function publicacionDe(datos: DatosDelSitio, pathname: string): Publicacion | undefined {
  const ruta = sinBarraFinal(pathname);
  return ruta.startsWith(BLOG)
    ? datos.articulos.find((articulo) => articulo.ruta === ruta.slice(BLOG.length - 1))
    : datos.paginas.find((pagina) => pagina.ruta === ruta);
}

export const tituloDe = (ruta: string, titulo: string) =>
  ruta === '/' ? titulo : `${titulo} | CartaCloud`;

export function Sitio({ carga }: { carga: Carga }) {
  const { pathname } = useLocation();
  const [demo, setDemo] = useState(false);
  const pedirDemo = useCallback(() => {
    setDemo(true);
  }, []);
  const datos = typeof carga === 'string' ? null : carga;
  const sitio = useMemo(
    () => ({ datos: datos ?? { ajustes: null, paginas: [], articulos: [] }, pedirDemo }),
    [datos, pedirDemo],
  );
  const pagina = datos === null ? undefined : publicacionDe(datos, pathname);
  const titulo = pagina === undefined ? 'CartaCloud' : tituloDe(pathname, pagina.titulo);
  useEffect(() => {
    document.title = titulo;
    window.scrollTo(0, 0);
  }, [titulo, pathname]);

  return (
    <ContextoDelSitio value={sitio}>
      <Colores />
      <a className="saltar" href="#contenido">
        Ir al contenido
      </a>
      <Cabecera ajustes={sitio.datos.ajustes} />
      <main id="contenido" key={pathname}>
        {carga === 'cargando' && (
          <div className="mensaje" role="status">
            <span className="solo-lector">Cargando</span>
          </div>
        )}
        {carga === 'error' && (
          <section className="ancho mensaje" role="alert">
            <h1>No pudimos cargar la página</h1>
            <p>Revisa tu conexión y vuelve a intentarlo.</p>
            <button
              type="button"
              className="boton boton-fuerte"
              onClick={() => {
                location.reload();
              }}
            >
              Volver a cargar
            </button>
          </section>
        )}
        {datos !== null &&
          (pagina === undefined ? (
            <NoEncontrada />
          ) : pathname.startsWith(BLOG) ? (
            <Articulo key={pagina.ruta} resumen={pagina} datos={datos} />
          ) : (
            <Secciones secciones={pagina.contenido.secciones} />
          ))}
      </main>
      <Pie ajustes={sitio.datos.ajustes} />
      {demo && (
        <PanelDeDemo
          alCerrar={() => {
            setDemo(false);
          }}
        />
      )}
    </ContextoDelSitio>
  );
}
