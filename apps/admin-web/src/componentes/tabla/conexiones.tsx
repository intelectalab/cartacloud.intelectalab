import { SearchX, type LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router';
import type { Parametros } from '../../api/cliente';
import { usePeticion, type Consulta } from '../../api/contexto';
import { RUTAS, type NombreDeRuta } from '../../api/rutas';
import type { Descarga } from '../Descargar';
import { Cargando, ErrorDeCarga, Vacio } from '../Estados';
import { procesarFilas } from './filas';
import {
  avanzar,
  cursorActual,
  guardarFilasPorPagina,
  INICIO,
  leerFilasPorPagina,
  retroceder,
  type FilasPorPagina,
  type Recorrido,
} from './paginas';
import { Tabla, type Comunes, type Filtro, type OrdenElegido } from './Tabla';

const ESPERA_AL_ESCRIBIR = 350;

function useFilas() {
  const [porPagina, setPorPagina] = useState(leerFilasPorPagina);
  return {
    porPagina,
    elegir: (filas: FilasPorPagina) => {
      guardarFilasPorPagina(filas);
      setPorPagina(filas);
    },
  };
}

function useFiltrosEnDireccion(lista: readonly Filtro[], alCambiar: () => void) {
  const [parametros, setParametros] = useSearchParams();
  const valores: Record<string, string> = {};
  for (const { id, opciones } of lista) {
    const valor = parametros.get(id);
    if (valor !== null && opciones.some((opcion) => opcion.valor === valor)) valores[id] = valor;
  }
  return {
    lista,
    valores,
    alCambiar: (id: string, valor: string | null) => {
      alCambiar();
      setParametros(
        (anteriores) => {
          if (valor === null) anteriores.delete(id);
          else anteriores.set(id, valor);
          return anteriores;
        },
        { replace: true, preventScrollReset: true },
      );
    },
  };
}

function estadoDe(
  consulta: Consulta<unknown>,
  cuantas: number,
  buscando: boolean,
  vacia: string,
  icono?: LucideIcon,
) {
  if (consulta.tipo === 'cargando') return <Cargando />;
  if (consulta.tipo === 'error') {
    return <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />;
  }
  if (consulta.tipo === 'lista' && cuantas > 0) return undefined;
  if (consulta.tipo === 'lista' && buscando) {
    return (
      <Vacio icono={SearchX} titulo="Nada coincide">
        Prueba con otra palabra o quita los filtros.
      </Vacio>
    );
  }
  return <Vacio icono={icono} titulo={vacia} />;
}

export function TablaCompleta<T>({
  consulta,
  filasDe,
  filtros: definidos = [],
  vacia,
  icono,
  exportar,
  ...comunes
}: Comunes<T> & {
  exportar?: Descarga;
  consulta: Consulta<unknown>;
  filasDe: readonly T[];
  filtros?: readonly (Filtro & { cumple: (fila: T, valor: string) => boolean })[];
  vacia: string;
  icono?: LucideIcon;
}) {
  const [buscar, setBuscar] = useState('');
  const [orden, setOrden] = useState<OrdenElegido | null>(null);
  const [pagina, setPagina] = useState(0);
  const { porPagina, elegir } = useFilas();
  const alInicio = () => {
    setPagina(0);
  };
  const filtros = useFiltrosEnDireccion(definidos, alInicio);
  const columna = comunes.columnas.find(({ id }) => id === orden?.columna);
  const { visibles, total, paginas, ...actual } = procesarFilas(filasDe, {
    buscar,
    textoDe: (fila) => comunes.columnas.map(({ valor }) => valor(fila) ?? '').join(' '),
    filtro: (fila) =>
      definidos.every(({ id, cumple }) => {
        const valor = filtros.valores[id];
        return valor === undefined || cumple(fila, valor);
      }),
    orden: columna && orden ? { valor: columna.valor, ascendente: orden.ascendente } : null,
    pagina,
    porPagina,
  });
  const primera = actual.pagina * porPagina;
  const buscando = buscar.trim() !== '' || Object.keys(filtros.valores).length > 0;

  return (
    <Tabla
      {...comunes}
      filas={visibles}
      descarga={exportar}
      estado={estadoDe(consulta, visibles.length, buscando, vacia, icono)}
      busqueda={{
        valor: buscar,
        alCambiar: (texto) => {
          setBuscar(texto);
          alInicio();
        },
      }}
      filtros={filtros}
      orden={{ valor: orden, alCambiar: setOrden }}
      paginas={{
        porPagina,
        alCambiarFilas: (filas) => {
          elegir(filas);
          alInicio();
        },
        texto:
          total === 0
            ? 'Sin filas'
            : `${String(primera + 1)} a ${String(primera + visibles.length)} de ${String(total)}`,
        anterior:
          actual.pagina > 0
            ? () => {
                setPagina(actual.pagina - 1);
              }
            : null,
        siguiente:
          actual.pagina < paginas - 1
            ? () => {
                setPagina(actual.pagina + 1);
              }
            : null,
      }}
    />
  );
}

export function TablaPorCursor<T>({
  ruta,
  subruta,
  parametros,
  filtros: definidos = [],
  sinBusqueda,
  vacia,
  icono,
  version = 0,
  exportar,
  ...comunes
}: Comunes<T> & {
  exportar?: string;
  ruta: NombreDeRuta;
  subruta?: string;
  parametros: Parametros;
  filtros?: readonly Filtro[];
  sinBusqueda?: string;
  vacia: string;
  icono?: LucideIcon;
  version?: number;
}) {
  const [texto, setTexto] = useState('');
  const [buscar, setBuscar] = useState('');
  const [{ de, recorrido }, setLugar] = useState<{ de: string; recorrido: Recorrido }>({
    de: '',
    recorrido: INICIO,
  });
  const { porPagina, elegir } = useFilas();
  const filtros = useFiltrosEnDireccion(definidos, () => undefined);

  useEffect(() => {
    const espera = setTimeout(() => {
      setBuscar(texto.trim());
    }, ESPERA_AL_ESCRIBIR);
    return () => {
      clearTimeout(espera);
    };
  }, [texto]);

  const consultados = { ...parametros, ...filtros.valores, q: buscar === '' ? undefined : buscar };
  const lista = JSON.stringify([consultados, porPagina, version, subruta]);
  const camino = de === lista ? recorrido : INICIO;
  const tramo = { cursor: cursorActual(camino), limite: porPagina };
  const consulta = usePeticion(ruta, JSON.stringify([lista, tramo]), (cliente, senal) =>
    cliente.listar<T>(
      subruta === undefined ? RUTAS[ruta].ruta : `${RUTAS[ruta].ruta}/${subruta}`,
      consultados,
      tramo,
      senal,
    ),
  );
  const pagina = consulta.tipo === 'lista' ? consulta.datos : null;
  const filas = pagina?.datos ?? [];
  const siguiente = pagina?.siguienteCursor ?? null;
  const buscando = buscar !== '' || Object.keys(filtros.valores).length > 0;

  return (
    <Tabla
      {...comunes}
      filas={filas}
      descarga={exportar === undefined ? undefined : { reporte: exportar, parametros: consultados }}
      estado={estadoDe(consulta, pagina?.datos.length ?? 0, buscando, vacia, icono)}
      busqueda={{ valor: texto, alCambiar: setTexto, motivo: sinBusqueda ?? null }}
      filtros={filtros}
      orden={{
        valor: null,
        alCambiar: () => undefined,
        motivo: 'Esta lista tiene un orden fijo. Usa el buscador',
      }}
      paginas={{
        porPagina,
        alCambiarFilas: elegir,
        texto: `Página ${String(camino.length)}`,
        anterior:
          camino.length > 1
            ? () => {
                setLugar({ de: lista, recorrido: retroceder(camino) });
              }
            : null,
        siguiente:
          siguiente === null
            ? null
            : () => {
                setLugar({ de: lista, recorrido: avanzar(camino, siguiente) });
              },
      }}
    />
  );
}
