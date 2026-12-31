import { CalendarClock, Plus, Tag, Tags } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { ErrorDeCarga, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { listarTodo } from '../recursos/useTodo';
import { fechaCorta, soles } from '../util/formato';
import { AnularPrecio } from './AnularPrecio';
import { NuevoPrecio } from './NuevoPrecio';
import type { ListaDePrecio, Plato, Precio } from './tipos';

type PlatoConPrecio = Pick<Plato, 'id' | 'activo' | 'precios'>;
type Programado = Precio & { lista: string };

function Programados({ plato, version }: { plato: PlatoConPrecio; version: number }) {
  const [anulando, setAnulando] = useState<Programado | null>(null);
  const consulta = usePeticion(
    'listasDePrecio',
    JSON.stringify([plato.id, version]),
    async (cliente, senal) => {
      const { ruta } = RUTAS.listasDePrecio;
      const listas = await listarTodo<ListaDePrecio>(cliente, ruta, {}, senal);
      const precios = await Promise.all(
        listas.map(async ({ id, nombre }) => {
          const suyos = await listarTodo<Precio>(
            cliente,
            `${ruta}/${String(id)}/precios`,
            { producto_id: String(plato.id) },
            senal,
          );
          return suyos
            .filter(({ programado }) => programado)
            .map((precio) => ({ ...precio, lista: nombre }));
        }),
      );
      return precios
        .flat()
        .sort((a, b) => Date.parse(a.vigente_desde) - Date.parse(b.vigente_desde));
    },
  );
  if (consulta.tipo === 'error') {
    return <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />;
  }
  if (consulta.tipo !== 'lista' || consulta.datos.length === 0) return null;
  return (
    <>
      <h3 className="renglones-titulo">Programados</h3>
      <ul className="renglones">
        {consulta.datos.map((precio) => (
          <li key={precio.id}>
            <span className="renglon-icono">
              <CalendarClock size={19} aria-hidden />
            </span>
            <span>
              {precio.lista}
              <small>Desde el {fechaCorta(precio.vigente_desde)}</small>
            </span>
            <strong className="renglon-valor">{soles(precio.precio_cent)}</strong>
            <Boton
              variante="tenue"
              onClick={() => {
                setAnulando(precio);
              }}
            >
              Anular
            </Boton>
          </li>
        ))}
      </ul>
      {anulando !== null && (
        <AnularPrecio
          precio={anulando}
          alCerrar={() => {
            setAnulando(null);
          }}
          alTerminar={() => {
            setAnulando(null);
            consulta.recargar();
          }}
        />
      )}
    </>
  );
}

export function PreciosDelPlato({
  plato,
  recargar,
}: {
  plato: PlatoConPrecio;
  recargar: () => void;
}) {
  const { capacidades } = useSesion();
  const conFiltros = useConFiltros();
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  const puede = capacidades.has('precio.editar');
  const motivo = !puede
    ? 'Tu rol no permite cambiar precios'
    : plato.activo
      ? null
      : 'Primero reactiva el plato';
  return (
    <Tarjeta
      titulo="Precios"
      explica="Un precio no se corrige: se crea otro que lo reemplaza. Así tus ventas pasadas conservan el suyo."
      accion={
        <Boton
          icono={Plus}
          motivo={motivo}
          onClick={() => {
            setCreando(true);
          }}
        >
          Nuevo precio
        </Boton>
      }
    >
      {plato.precios.length === 0 ? (
        <Vacio icono={Tags} titulo="Todavía no tiene precio">
          Ponle uno para poder venderlo.
        </Vacio>
      ) : (
        <ul className="renglones">
          {plato.precios.map(({ lista_precio_id, lista, precio_cent }) => (
            <li key={lista_precio_id}>
              <span className="renglon-icono">
                <Tag size={19} aria-hidden />
              </span>
              {puede ? (
                <Link to={conFiltros(`/carta/precios/${String(lista_precio_id)}`)}>{lista}</Link>
              ) : (
                <span>{lista}</span>
              )}
              <strong className="renglon-valor">{soles(precio_cent)}</strong>
            </li>
          ))}
        </ul>
      )}
      {puede && <Programados plato={plato} version={version} />}
      {creando && (
        <NuevoPrecio
          plato={String(plato.id)}
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}
