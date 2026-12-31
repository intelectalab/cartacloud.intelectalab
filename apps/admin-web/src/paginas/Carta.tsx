import {
  ArrowRight,
  BookOpen,
  ChartScatter,
  CircleSlash,
  FileUp,
  FolderTree,
  Lightbulb,
  ListChecks,
  Percent,
  Store,
  Tags,
  TicketPercent,
  UtensilsCrossed,
  type LucideIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Agotados } from '../carta/Agotados';
import { ImportarCarta } from '../carta/ImportarCarta';
import { ListaDeCombos } from '../carta/ListaDeCombos';
import { ListaDePlatos } from '../carta/ListaDePlatos';
import { MargenPorPlato } from '../carta/MargenPorPlato';
import { Promociones } from '../carta/Promociones';
import { SegunCarta } from '../carta/SegunCarta';
import { Sugerencias } from '../carta/Sugerencias';
import { Vacio } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { Tarjeta } from '../componentes/Tarjeta';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { ConIndice, type EntradaDelIndice } from '../estructura/ConIndice';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import {
  CUADRANTES,
  GraficoDeCuadrantes,
  MarcaDeCuadrante,
  type Cuadrante,
  mapaDe,
  type Ingenieria,
  type Plato,
  type PlatoClasificado,
} from '../graficos/Cuadrantes';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { numero, soles } from '../util/formato';

const ORDEN: readonly Cuadrante[] = ['estrella', 'caballo_de_batalla', 'rompecabezas', 'perro'];

function Ficha({ plato }: { plato: PlatoClasificado }) {
  const { capacidades } = useSesion();
  const conFiltros = useConFiltros();
  const { nombre, que, consejo } = CUADRANTES[plato.cuadrante];
  return (
    <div className="ficha">
      <h3>{plato.nombre}</h3>
      <p className="ficha-tipo">
        <MarcaDeCuadrante cuadrante={plato.cuadrante} />
        <span>
          <strong>{nombre}</strong> {que}
        </span>
      </p>
      <dl className="datos">
        <div>
          <dt>Unidades</dt>
          <dd>{numero(plato.unidades_mil)}</dd>
        </div>
        <div>
          <dt>Deja por unidad</dt>
          <dd>{soles(plato.contribucion_unit_cent)}</dd>
        </div>
        <div>
          <dt>Dejó en total</dt>
          <dd>{soles(plato.contribucion_total_cent)}</dd>
        </div>
      </dl>
      <p>{consejo}</p>
      {capacidades.has('catalogo.editar') && (
        <Link
          className="boton boton-secundario"
          to={conFiltros(`/carta/platos/${String(plato.producto_id)}`)}
        >
          Ver el plato
          <ArrowRight size={17} aria-hidden />
        </Link>
      )}
    </div>
  );
}

const tipoDe = ({ cuadrante, contribucion_unit_cent, unidades_mil }: Plato): string =>
  cuadrante !== null
    ? CUADRANTES[cuadrante].nombre
    : unidades_mil === 0
      ? 'Sin ventas'
      : contribucion_unit_cent === null
        ? 'Falta su costo'
        : 'Sin comparación';

function Menu({ local }: { local: string }) {
  const { desde, hasta } = useFiltros();
  const { capacidades } = useSesion();
  const [categoria, setCategoria] = useState('');
  const consulta = useConsulta<Ingenieria>('ingenieriaDeMenu', {
    local_id: local,
    desde,
    hasta,
    categoria_id: categoria === '' ? undefined : categoria,
  });
  const [elegido, setElegido] = useState<number | null>(null);
  return (
    <SegunCarta
      consulta={consulta}
      icono={BookOpen}
      espera="El mapa de tu carta aparecerá aquí"
      explica="Cada plato según cuánto se vende y cuánto deja."
    >
      {(datos) => {
        if (datos.platos.length === 0 && categoria === '') {
          return <Vacio icono={BookOpen} titulo="Todavía no hay ventas en este periodo" />;
        }
        const mapa = mapaDe(datos);
        const plato = mapa?.platos.find(({ producto_id }) => producto_id === elegido);
        return (
          <>
            <ListaDesplegable
              nombre="Categoría"
              valor={categoria}
              opciones={[
                { valor: '', nombre: 'Toda la carta' },
                ...datos.categorias.map(({ id, nombre }) => ({ valor: String(id), nombre })),
              ]}
              alElegir={(elegida) => {
                setCategoria(elegida);
                setElegido(null);
              }}
            />
            {mapa === null ? (
              <Vacio
                icono={ChartScatter}
                titulo="Todavía no se puede comparar"
                explica="Hacen falta platos vendidos con receta y costo."
              />
            ) : (
              <div className="con-ficha">
                <GraficoDeCuadrantes
                  datos={mapa}
                  elegido={elegido}
                  alElegir={(tocado) => {
                    setElegido(tocado?.producto_id ?? null);
                  }}
                />
                {plato ? (
                  <Ficha plato={plato} />
                ) : (
                  <div className="ficha">
                    <h3>Toca un plato</h3>
                    <ul className="leyenda">
                      {ORDEN.map((cuadrante) => (
                        <li key={cuadrante}>
                          <MarcaDeCuadrante cuadrante={cuadrante} />
                          <span>
                            <strong>{CUADRANTES[cuadrante].nombre}</strong>{' '}
                            {CUADRANTES[cuadrante].que}
                          </span>
                        </li>
                      ))}
                    </ul>
                  </div>
                )}
              </div>
            )}
            <TablaCompleta<Plato>
              nombre="platos por contribución"
              consulta={consulta}
              exportar={{
                reporte: 'ingenieria_menu',
                parametros: { local_id: local, desde, hasta, categoria_id: categoria },
              }}
              filasDe={datos.platos}
              vacia="Todavía no hay ventas en este periodo"
              claveDe={({ producto_id }) => String(producto_id)}
              {...(capacidades.has('catalogo.editar')
                ? {
                    destinoDe: ({ producto_id }: Plato) => `/carta/platos/${String(producto_id)}`,
                  }
                : {})}
              filtros={[
                {
                  id: 'tipo',
                  nombre: 'Tipo de plato',
                  opciones: ORDEN.map((valor) => ({ valor, nombre: CUADRANTES[valor].nombre })),
                  cumple: ({ cuadrante }, valor) => cuadrante === valor,
                },
              ]}
              columnas={[
                { id: 'nombre', titulo: 'Plato', valor: ({ nombre }) => nombre },
                {
                  id: 'cuadrante',
                  titulo: 'Tipo',
                  valor: tipoDe,
                  celda: (fila) =>
                    fila.cuadrante === null ? (
                      tipoDe(fila)
                    ) : (
                      <span className="con-marca">
                        <MarcaDeCuadrante cuadrante={fila.cuadrante} />
                        {tipoDe(fila)}
                      </span>
                    ),
                },
                {
                  id: 'unidades',
                  titulo: 'Unidades',
                  numerica: true,
                  valor: ({ unidades_mil }) => unidades_mil,
                  celda: ({ unidades_mil }) => numero(unidades_mil),
                },
                {
                  id: 'unidad',
                  titulo: 'Deja por unidad',
                  numerica: true,
                  valor: ({ contribucion_unit_cent }) => contribucion_unit_cent,
                  celda: ({ contribucion_unit_cent }) =>
                    contribucion_unit_cent === null ? null : soles(contribucion_unit_cent),
                },
                {
                  id: 'total',
                  titulo: 'Dejó en total',
                  numerica: true,
                  valor: ({ contribucion_total_cent }) => contribucion_total_cent,
                  celda: ({ contribucion_total_cent }) =>
                    contribucion_total_cent === null ? null : soles(contribucion_total_cent),
                },
              ]}
            />
          </>
        );
      }}
    </SegunCarta>
  );
}

function Margen() {
  const { local } = useFiltros();
  if (local === null) {
    return (
      <Vacio
        icono={Store}
        titulo="Elige un local en la barra de arriba"
        explica="Los platos se comparan dentro de la carta de cada local."
      />
    );
  }
  return <Menu key={local} local={local} />;
}

const seccion = (
  id: string,
  grupo: string,
  nombre: string,
  icono: LucideIcon,
  contenido: ReactNode,
  explica?: string,
): EntradaDelIndice => ({
  id,
  grupo,
  nombre,
  icono,
  contenido: (
    <Tarjeta titulo={nombre} {...(explica === undefined ? {} : { explica })}>
      {contenido}
    </Tarjeta>
  ),
});

export const SECCIONES_DE_LA_CARTA: readonly EntradaDelIndice[] = [
  seccion('margen', 'Margen', 'Qué deja más dinero', ChartScatter, <Margen />),
  seccion(
    'costos',
    'Margen',
    'Margen de cada plato',
    Percent,
    <MargenPorPlato />,
    'Cuánto queda de cada plato con el precio y los costos de hoy, sin contar impuestos.',
  ),
  seccion('platos', 'Carta', 'Platos', BookOpen, <ListaDePlatos />),
  seccion(
    'combos',
    'Carta',
    'Combos',
    UtensilsCrossed,
    <ListaDeCombos />,
    'Varios platos a un solo precio. Cada uno llega a su área de preparación.',
  ),
  seccion(
    'categorias',
    'Carta',
    'Categorías',
    FolderTree,
    <ListaDeRecurso recurso="categorias" icono={FolderTree} />,
  ),
  seccion(
    'opciones',
    'Carta',
    'Opciones',
    ListChecks,
    <ListaDeRecurso recurso="gruposDeOpciones" icono={ListChecks} />,
    'Lo que se pregunta al pedir un plato: término, acompañamiento o extras.',
  ),
  seccion(
    'importar',
    'Carta',
    'Subir desde Excel',
    FileUp,
    <ImportarCarta />,
    'Agrega platos nuevos. No cambia los que ya tienes.',
  ),
  seccion(
    'precios',
    'Venta',
    'Listas de precios',
    Tags,
    <ListaDeRecurso recurso="listasDePrecio" icono={Tags} />,
    'Usa una lista por cada forma de vender: salón, delivery o aplicaciones.',
  ),
  {
    id: 'promociones',
    grupo: 'Venta',
    nombre: 'Promociones',
    icono: TicketPercent,
    contenido: <Promociones />,
  },
  {
    id: 'sugerencias',
    grupo: 'Venta',
    nombre: 'Sugerencias',
    icono: Lightbulb,
    contenido: <Sugerencias />,
  },
  seccion('agotados', 'Venta', 'Agotados', CircleSlash, <Agotados />),
];

export const Carta = () => (
  <ConIndice base="carta" nombre="Secciones de la carta" entradas={SECCIONES_DE_LA_CARTA} />
);
