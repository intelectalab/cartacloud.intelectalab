import type { Elemento, Publicacion, Seccion, Texto } from '@cartacloud/contenido-sitio';
import { ArrowRight, Check, ChevronDown, Search } from 'lucide-react';
import { createElement, useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useSitio } from '../datos';
import { DEMOSTRACIONES } from '../escenas';
import { Formulario } from '../Formulario';
import { Figura } from '../iconos';
import { Botones, Ir } from '../Ir';
import { Escrito } from '../Texto';
import { clases, hay, sinTildes, soles } from '../util';

interface Propiedades {
  seccion: Seccion;
}

const Pronto = () => <span className="pronto">Próximamente</span>;

function Titulo({ titulo, texto }: { titulo: Texto; texto?: Texto }) {
  if (!hay(titulo) && !hay(texto)) return null;
  return (
    <header className="titulo">
      {hay(titulo) && <h2>{titulo}</h2>}
      {hay(texto) && <p>{texto}</p>}
    </header>
  );
}

const demostracionDe = (escena: Texto): ReactNode => {
  const Demostracion = DEMOSTRACIONES[escena ?? ''];
  return Demostracion === undefined ? null : createElement(Demostracion);
};

export function Portada({ seccion: { titulo, texto, botones, escena } }: Propiedades) {
  const demostracion = demostracionDe(escena);
  return (
    <section
      className={clases(
        'portada',
        escena === 'caja' && 'portada-caja',
        demostracion === null && 'portada-sola',
      )}
    >
      <div className="ancho">
        <div className="portada-texto">
          <h1>{titulo}</h1>
          {hay(texto) && <p>{texto}</p>}
          <Botones botones={botones} />
        </div>
        {demostracion}
      </div>
    </section>
  );
}

function Escena({ seccion: { titulo, texto, puntos, botones, escena, lado } }: Propiedades) {
  return (
    <section className={clases('ancho escena', lado === 'izquierda' && 'escena-izquierda')}>
      <div>
        <Titulo titulo={titulo} texto={texto} />
        <ul className="puntos">
          {(puntos ?? []).filter(hay).map((punto) => (
            <li key={punto}>
              <Check size={18} aria-hidden />
              {punto}
            </li>
          ))}
        </ul>
        <Botones botones={botones} />
      </div>
      {demostracionDe(escena)}
    </section>
  );
}

function Tarjeta({ elemento: { icono, titulo, texto, estado, destino } }: { elemento: Elemento }) {
  const dentro = (
    <>
      <Figura nombre={icono} size={26} />
      <span>
        <b>
          {titulo}
          {estado === 'pronto' && <Pronto />}
        </b>
        {hay(texto) && <span>{texto}</span>}
      </span>
      {hay(destino) && <ArrowRight className="tarjeta-flecha" size={20} aria-hidden />}
    </>
  );
  return (
    <li className={clases(estado === 'pronto' && 'por-venir')}>
      {hay(destino) ? <Ir destino={destino}>{dentro}</Ir> : <div>{dentro}</div>}
    </li>
  );
}

function Tarjetas({ seccion: { titulo, texto, elementos } }: Propiedades) {
  return (
    <section className="ancho">
      <Titulo titulo={titulo} texto={texto} />
      <ul className="lista-con-iconos">
        {(elementos ?? []).map((elemento, i) => (
          <Tarjeta key={i} elemento={elemento} />
        ))}
      </ul>
    </section>
  );
}

function Pasos({ seccion: { titulo, texto, elementos } }: Propiedades) {
  return (
    <section className="ancho">
      <Titulo titulo={titulo} texto={texto} />
      <ol className="pasos">
        {(elementos ?? []).map((paso, i) => (
          <li key={i}>
            <b>{paso.titulo}</b>
            <span>{paso.texto}</span>
          </li>
        ))}
      </ol>
    </section>
  );
}

function Comparacion({ seccion: { titulo, elementos } }: Propiedades) {
  return (
    <section className="ancho">
      <Titulo titulo={titulo} />
      <ul className="comparacion">
        {(elementos ?? []).map(({ antes, ahora }, i) => (
          <li key={i}>
            <p>
              <span className="solo-lector">Hoy: </span>
              {antes}
            </p>
            <ArrowRight size={20} aria-hidden />
            <p>
              <span className="solo-lector">Con CartaCloud: </span>
              {ahora}
            </p>
          </li>
        ))}
      </ul>
    </section>
  );
}

function CifrasGrandes({ seccion: { titulo, elementos } }: Propiedades) {
  return (
    <section className="cifras-grandes">
      <div className="ancho">
        <Titulo titulo={titulo} />
        <dl>
          {(elementos ?? []).map(({ cifra, texto }, i) => (
            <div key={i}>
              <dt>{texto}</dt>
              <dd>{cifra}</dd>
            </div>
          ))}
        </dl>
      </div>
    </section>
  );
}

const porGrupo = (elementos: readonly Elemento[]): [string, Elemento[]][] => {
  const grupos = new Map<string, Elemento[]>();
  for (const elemento of elementos) {
    const grupo = elemento.grupo ?? '';
    grupos.set(grupo, [...(grupos.get(grupo) ?? []), elemento]);
  }
  return [...grupos];
};

const FILTROS = [
  { valor: '', nombre: 'Todas' },
  { valor: 'listo', nombre: 'Ya funcionan' },
  { valor: 'pronto', nombre: 'Próximamente' },
];

function Funciones({ seccion: { titulo, elementos } }: Propiedades) {
  const [filtro, setFiltro] = useState('');
  const visibles = (elementos ?? []).filter(({ estado }) => filtro === '' || estado === filtro);
  return (
    <section className="ancho">
      <Titulo titulo={titulo} />
      <div className="filtros" role="group" aria-label="Filtrar funciones">
        {FILTROS.map(({ valor, nombre }) => (
          <button
            key={valor}
            type="button"
            aria-pressed={valor === filtro}
            onClick={() => {
              setFiltro(valor);
            }}
          >
            {nombre}
          </button>
        ))}
      </div>
      {porGrupo(visibles).map(([grupo, funciones]) => (
        <div key={grupo} className="grupo">
          <h2>{grupo}</h2>
          <ul>
            {funciones.map((funcion) => (
              <li key={funcion.titulo}>
                <b>
                  {funcion.titulo}
                  {funcion.estado === 'pronto' && <Pronto />}
                </b>
                <span>{funcion.texto}</span>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </section>
  );
}

const MESES_DEL_ANO = 12;

function Planes({ seccion: { titulo } }: Propiedades) {
  const { ajustes } = useSitio().datos;
  const [anual, setAnual] = useState(false);
  const regalo = ajustes?.confirmado?.promociones === true ? (ajustes.meses_de_regalo ?? 0) : 0;
  const alMes = (cent: number) =>
    anual ? Math.round((cent * (MESES_DEL_ANO - regalo)) / MESES_DEL_ANO) : cent;
  return (
    <section className="ancho">
      <Titulo titulo={titulo} />
      {regalo > 0 && (
        <div className="filtros" role="group" aria-label="Forma de pago">
          <button
            type="button"
            aria-pressed={!anual}
            onClick={() => {
              setAnual(false);
            }}
          >
            Mensual
          </button>
          <button
            type="button"
            aria-pressed={anual}
            onClick={() => {
              setAnual(true);
            }}
          >
            Anual, con {regalo} meses de regalo
          </button>
        </div>
      )}
      <div className="planes">
        {(ajustes?.planes ?? []).map(({ nombre, para, precio_cent, destacado, incluye }) => (
          <article key={nombre} className={clases(destacado === true && 'plan-destacado')}>
            <h2>{nombre}</h2>
            <p>{para}</p>
            {typeof precio_cent === 'number' && (
              <div className="precio">
                <b>{soles(alMes(precio_cent), alMes(precio_cent) % 100 !== 0)}</b>
                <span>al mes por local</span>
              </div>
            )}
            <Link
              className={clases('boton', destacado === true ? 'boton-fuerte' : 'boton-suave')}
              to={`/contacto?plan=${encodeURIComponent(nombre ?? '')}`}
            >
              Pedir demo
            </Link>
            <ul className="puntos">
              {(incluye ?? []).map(({ texto, estado }) => (
                <li key={texto} className={clases(estado === 'pronto' && 'por-venir')}>
                  <Check size={18} aria-hidden />
                  <span>
                    {texto}
                    {estado === 'pronto' && <Pronto />}
                  </span>
                </li>
              ))}
            </ul>
          </article>
        ))}
      </div>
      {ajustes?.confirmado?.precios !== true && (
        <p className="aclaracion centrada">Precios referenciales en soles.</p>
      )}
    </section>
  );
}

function Preguntas({ seccion: { titulo, elementos, buscador } }: Propiedades) {
  const [busqueda, setBusqueda] = useState('');
  const buscado = sinTildes(busqueda.trim());
  const visibles = (elementos ?? []).filter(({ pregunta, respuesta }) =>
    sinTildes(`${pregunta ?? ''} ${respuesta ?? ''}`).includes(buscado),
  );
  return (
    <section className="ancho preguntas">
      <Titulo titulo={titulo} />
      <div>
        {buscador === true && (
          <label className="busqueda">
            <Search size={19} aria-hidden />
            <span className="solo-lector">Buscar una pregunta</span>
            <input
              type="search"
              placeholder="Busca por tema, como boletas"
              value={busqueda}
              onChange={(evento) => {
                setBusqueda(evento.target.value);
              }}
            />
          </label>
        )}
        {porGrupo(visibles).map(([grupo, preguntas]) => (
          <div key={grupo}>
            {grupo !== '' && <h2 className="preguntas-grupo">{grupo}</h2>}
            {preguntas.map(({ pregunta, respuesta }) => (
              <details key={pregunta}>
                <summary>
                  {pregunta}
                  <ChevronDown size={20} aria-hidden />
                </summary>
                <p>{respuesta}</p>
              </details>
            ))}
          </div>
        ))}
        {visibles.length === 0 && buscador === true && (
          <p>No encontramos esa pregunta. Déjanos tus datos y te respondemos.</p>
        )}
      </div>
    </section>
  );
}

export function TarjetaDeArticulo({
  articulo: { ruta, titulo, contenido },
}: {
  articulo: Publicacion;
}) {
  return (
    <li>
      <Link to={`/blog${ruta}`}>
        <span className="articulo-figura">
          {hay(contenido.imagen) ? (
            <img src={contenido.imagen} alt="" loading="lazy" />
          ) : (
            <Figura nombre={contenido.icono} size={44} />
          )}
        </span>
        <b>{titulo}</b>
        <span>{contenido.descripcion}</span>
      </Link>
    </li>
  );
}

function Articulos({ seccion: { titulo, cantidad } }: Propiedades) {
  const { articulos } = useSitio().datos;
  const visibles = (cantidad ?? 0) > 0 ? articulos.slice(0, cantidad ?? 0) : articulos;
  if (visibles.length === 0) return null;
  return (
    <section className="ancho">
      <Titulo titulo={titulo} />
      <ul className="articulos">
        {visibles.map((articulo) => (
          <TarjetaDeArticulo key={articulo.ruta} articulo={articulo} />
        ))}
      </ul>
    </section>
  );
}

function Llamado({ seccion: { titulo, texto, botones } }: Propiedades) {
  return (
    <section className="llamado">
      <div className="ancho">
        <Titulo titulo={titulo} texto={texto} />
        <Botones botones={botones} />
      </div>
    </section>
  );
}

function ConFormulario({ seccion: { titulo, texto } }: Propiedades) {
  return (
    <section className="ancho contacto">
      <div>
        <h1>{titulo}</h1>
        <p>{texto}</p>
      </div>
      <Formulario origen="contacto" />
    </section>
  );
}

function ConTexto({ seccion: { titulo, cuerpo } }: Propiedades) {
  return (
    <section className="ancho lectura">
      {hay(titulo) && <h1>{titulo}</h1>}
      {hay(cuerpo) && <Escrito>{cuerpo}</Escrito>}
    </section>
  );
}

function Imagen({ seccion: { imagen, descripcion, texto } }: Propiedades) {
  if (!hay(imagen)) return null;
  return (
    <figure className="ancho lectura">
      <img src={imagen} alt={descripcion ?? ''} loading="lazy" />
      {hay(texto) && <figcaption>{texto}</figcaption>}
    </figure>
  );
}

const BLOQUES = {
  portada: Portada,
  escena: Escena,
  tarjetas: Tarjetas,
  pasos: Pasos,
  comparacion: Comparacion,
  cifras: CifrasGrandes,
  funciones: Funciones,
  planes: Planes,
  preguntas: Preguntas,
  articulos: Articulos,
  llamado: Llamado,
  formulario: ConFormulario,
  texto: ConTexto,
  imagen: Imagen,
};

export function Secciones({ secciones }: { secciones: readonly Seccion[] | null | undefined }) {
  return (secciones ?? []).map((seccion, i) =>
    createElement(BLOQUES[seccion.tipo], { key: `${String(i)}${seccion.tipo}`, seccion }),
  );
}
