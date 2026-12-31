import { useConsulta, useEnvio } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useArrastre } from '@panel/componentes/arrastre';
import { useAvisar } from '@panel/componentes/Avisos';
import { Boton } from '@panel/componentes/Boton';
import { SegunConsulta } from '@panel/componentes/Estados';
import { Informacion } from '@panel/componentes/Informacion';
import { ListaDesplegable } from '@panel/componentes/ListaDesplegable';
import { hoyEnLima } from '@panel/util/fechas';
import { fechaCorta } from '@panel/util/formato';
import { ListFilter, Pencil, Search } from 'lucide-react';
import { useState, type ComponentProps } from 'react';
import { Link, useSearchParams } from 'react-router';
import { DarSeguimiento } from './DarSeguimiento';
import { DescargarInteresados } from './DescargarInteresados';
import { Etapa } from './Etapa';
import { filtrosDe, useFiltrosDeInteresados, type Resumen } from './filtros';
import { ETAPAS, nombreDeEtapa, tocaContactar, type Interesado } from './interesado';

interface Columna {
  estado: string;
  total: number;
  datos: Interesado[];
}

interface Movimiento {
  sobre: Columna[];
  quien: Interesado;
  estado: string;
}

const conMovimientos = (etapas: Columna[], movimientos: readonly Movimiento[]): Columna[] =>
  movimientos
    .filter(({ sobre }) => sobre === etapas)
    .reduce(
      (columnas, { quien, estado }) =>
        columnas.map((columna) => {
          const datos = columna.datos.filter(({ id }) => id !== quien.id);
          const salen = columna.datos.length - datos.length;
          return columna.estado === estado
            ? {
                ...columna,
                total: columna.total + 1 - salen,
                datos: [{ ...quien, estado }, ...datos],
              }
            : { ...columna, total: columna.total - salen, datos };
        }),
      etapas,
    );

function Tarjeta({
  de,
  alMover,
  ...arrastre
}: { de: Interesado; alMover: () => void } & ComponentProps<'li'>) {
  const { id, nombre, local_nombre: local, telefono, origen, proximo_contacto: proximo } = de;
  return (
    <li className="ficha-corta" {...arrastre}>
      <div>
        <Link to={`/interesados/${String(id)}`}>{local ?? nombre}</Link>
        {local !== null && <span>{nombre}</span>}
        <span>{telefono}</span>
        <small>
          {origen}, {fechaCorta(de.creado_en)}
        </small>
        {tocaContactar(de, hoyEnLima()) && proximo !== null && (
          <span className="insignia insignia-atencion">Contactar: {fechaCorta(proximo)}</span>
        )}
      </div>
      <Boton
        icono={Pencil}
        nombre={`Mover o anotar a ${nombre}`}
        variante="tenue"
        onClick={alMover}
      />
    </li>
  );
}

export function Tablero({ resumen, alCambiar }: { resumen: Resumen; alCambiar: () => void }) {
  const { consultados, busqueda, filtros } = useFiltrosDeInteresados(filtrosDe(resumen, false));
  const consulta = useConsulta<{ etapas: Columna[] }>('prospectos', consultados, 'tablero');
  const [parametros] = useSearchParams();
  const [abiertos, setAbiertos] = useState(false);
  const [elegido, setElegido] = useState<Interesado | null>(null);
  const [movimientos, setMovimientos] = useState<Movimiento[]>([]);
  const { enviar } = useEnvio();
  const avisar = useAvisar();
  const actualizar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
    alCambiar();
  };
  const pasar = async (quien: Interesado, estado: string) => {
    if (estado === 'perdido') {
      setElegido({ ...quien, estado });
      return;
    }
    if (consulta.tipo !== 'lista') return;
    const movimiento = { sobre: consulta.datos.etapas, quien, estado };
    setMovimientos((previos) => [...previos, movimiento]);
    const hecho = await enviar(
      'modificar',
      `${RUTAS.prospectos.ruta}/${String(quien.id)}`,
      { estado },
      ({ detalle }) => {
        avisar('mal', `No se pudo mover a ${quien.nombre}. ${detalle}`);
      },
    );
    if (hecho === null) {
      setMovimientos((previos) => previos.filter((uno) => uno !== movimiento));
      return;
    }
    avisar('bien', `${quien.nombre} pasó a ${nombreDeEtapa(estado)}`);
    actualizar();
  };
  const arrastre = useArrastre<Interesado>((quien, estado) => {
    void pasar(quien, estado);
  });
  const activos = Object.keys(filtros.valores).length;
  const enLista = (estado: string) => {
    const destino = new URLSearchParams(parametros);
    destino.set('ver', 'lista');
    destino.set('estado', estado);
    return `?${destino.toString()}`;
  };
  return (
    <div className="tabla-caja">
      <div className="tabla-barra">
        <label className="buscador">
          <Search size={16} aria-hidden />
          <input
            type="text"
            placeholder="Buscar"
            aria-label="Buscar en el tablero"
            value={busqueda.valor}
            onChange={(evento) => {
              busqueda.alCambiar(evento.target.value);
            }}
          />
        </label>
        <div className="tabla-botones">
          <Boton
            icono={ListFilter}
            abierto={abiertos}
            onClick={() => {
              setAbiertos(!abiertos);
            }}
          >
            Filtro
            {activos > 0 && <span className="cuenta">{activos}</span>}
          </Boton>
          <DescargarInteresados filtros={consultados} />
        </div>
      </div>
      {abiertos && (
        <div className="tabla-desplegada">
          {filtros.lista.map(({ id, nombre, opciones }) => (
            <div key={id} className="campo">
              <span className="campo-nombre">{nombre}</span>
              <ListaDesplegable
                nombre={nombre}
                valor={filtros.valores[id] ?? ''}
                opciones={[{ valor: '', nombre: 'Todos' }, ...opciones]}
                alElegir={(valor) => {
                  filtros.alCambiar(id, valor === '' ? null : valor);
                }}
              />
            </div>
          ))}
        </div>
      )}
      <SegunConsulta consulta={consulta} espera="El tablero de interesados">
        {({ etapas }) => (
          <div className="tablero" {...arrastre.tablero}>
            {conMovimientos(etapas, movimientos).map(({ estado, total, datos }) => (
              <section
                key={estado}
                aria-label={nombreDeEtapa(estado)}
                {...arrastre.columna(estado)}
              >
                <header>
                  <Etapa estado={estado} />
                  <b>{total}</b>
                  <Informacion sobre={nombreDeEtapa(estado)}>
                    {ETAPAS.find(({ valor }) => valor === estado)?.ayuda}
                  </Informacion>
                </header>
                {datos.length === 0 ? (
                  <p className="tablero-vacio">Nadie por ahora</p>
                ) : (
                  <ul>
                    {datos.map((uno) => (
                      <Tarjeta
                        key={uno.id}
                        de={uno}
                        {...arrastre.tarjeta(uno, estado)}
                        alMover={() => {
                          setElegido(uno);
                        }}
                      />
                    ))}
                  </ul>
                )}
                {total > datos.length && <Link to={enLista(estado)}>Ver los {total}</Link>}
              </section>
            ))}
          </div>
        )}
      </SegunConsulta>
      {elegido !== null && (
        <DarSeguimiento
          a={elegido}
          alCerrar={() => {
            setElegido(null);
          }}
          alTerminar={() => {
            setElegido(null);
            actualizar();
          }}
        />
      )}
    </div>
  );
}
