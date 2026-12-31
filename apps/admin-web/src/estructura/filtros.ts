import { useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router';
import { hoyOperativo, rangoDe, type Rango } from '../util/fechas';
import { useSesion } from './sesion';

const COMPARTIDOS = ['local', 'periodo'] as const;

export interface Filtros extends Rango {
  local: string | null;
  periodo: string;
  elegirLocal: (local: string | null) => void;
  elegirPeriodo: (periodo: string) => void;
}

export function useFiltros(): Filtros {
  const [parametros, setParametros] = useSearchParams();
  const sesion = useSesion();
  const pedido = parametros.get('local');
  const local = sesion.locales.some(({ id }) => id === pedido)
    ? pedido
    : sesion.todaLaEmpresa
      ? null
      : (sesion.locales[0]?.id ?? null);
  const periodo = parametros.get('periodo') ?? 'hoy';
  const hoy = hoyOperativo(
    sesion.locales
      .filter(({ id }) => local === null || id === local)
      .map(({ horaCorte }) => horaCorte),
  );

  return useMemo(() => {
    const cambiar = (nombre: string, valor: string | null) => {
      setParametros((anteriores) => {
        if (valor === null) anteriores.delete(nombre);
        else anteriores.set(nombre, valor);
        return anteriores;
      });
    };
    return {
      local,
      periodo,
      ...rangoDe(periodo, hoy),
      elegirLocal: (valor) => {
        cambiar('local', valor);
      },
      elegirPeriodo: (valor) => {
        cambiar('periodo', valor === 'hoy' ? null : valor);
      },
    };
  }, [hoy, local, periodo, setParametros]);
}

export function conFiltros(destino: string, actuales: URLSearchParams): string {
  const [ruta = '', consulta] = destino.split('?');
  const parametros = new URLSearchParams(consulta);
  for (const nombre of COMPARTIDOS) {
    const valor = actuales.get(nombre);
    if (valor !== null && !parametros.has(nombre)) parametros.set(nombre, valor);
  }
  const texto = parametros.toString();
  return `${ruta}${texto === '' ? '' : `?${texto}`}`;
}

export function useConFiltros(): (destino: string) => string {
  const [parametros] = useSearchParams();
  return useCallback((destino) => conFiltros(destino, parametros), [parametros]);
}
