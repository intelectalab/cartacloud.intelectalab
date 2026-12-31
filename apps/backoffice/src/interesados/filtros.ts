import type { Filtro } from '@panel/componentes/tabla/Tabla';
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router';
import { ETAPAS, LOCALES } from './interesado';

interface Cuenta {
  valor: string;
  cuantos: number;
}

export interface Resumen {
  cifras: {
    total: number;
    sin_contactar: number;
    por_contactar: number;
    con_demo: number;
    cierre_bp: number | null;
  };
  origenes: Cuenta[];
  planes: Cuenta[];
}

const ESPERA_AL_ESCRIBIR = 350;
const FECHAS = ['desde', 'hasta', 'contacto_desde', 'contacto_hasta'] as const;

const conCuenta = (cuentas: readonly Cuenta[]) =>
  cuentas.map(({ valor, cuantos }) => ({ valor, nombre: `${valor} (${String(cuantos)})` }));

export const filtrosDe = ({ origenes, planes }: Resumen, conEtapa: boolean): readonly Filtro[] => [
  ...(conEtapa ? [{ id: 'estado', nombre: 'Etapa', opciones: ETAPAS }] : []),
  { id: 'origen', nombre: 'Origen', opciones: conCuenta(origenes) },
  { id: 'plan', nombre: 'Plan', opciones: conCuenta(planes) },
  { id: 'locales', nombre: 'Locales', opciones: LOCALES },
  {
    id: 'por_contactar',
    nombre: 'Seguimiento',
    opciones: [{ valor: 'si', nombre: 'Toca hoy o está vencido' }],
  },
];

export function useFiltrosDeInteresados(lista: readonly Filtro[]) {
  const [parametros, setParametros] = useSearchParams();
  const buscado = parametros.get('q') ?? '';
  const [texto, setTexto] = useState(buscado);

  useEffect(() => {
    if (texto.trim() === buscado) return;
    const espera = setTimeout(() => {
      setParametros(
        (anteriores) => {
          if (texto.trim() === '') anteriores.delete('q');
          else anteriores.set('q', texto.trim());
          return anteriores;
        },
        { replace: true, preventScrollReset: true },
      );
    }, ESPERA_AL_ESCRIBIR);
    return () => {
      clearTimeout(espera);
    };
  }, [texto, buscado, setParametros]);

  const valores: Record<string, string> = {};
  for (const { id } of lista) {
    const valor = parametros.get(id);
    if (valor !== null) valores[id] = valor;
  }
  const consultados: Record<string, string> = { ...valores };
  for (const fecha of FECHAS) {
    const valor = parametros.get(fecha);
    if (valor !== null) consultados[fecha] = valor;
  }
  if (buscado !== '') consultados['q'] = buscado;

  return {
    consultados,
    busqueda: { valor: texto, alCambiar: setTexto },
    filtros: {
      lista,
      valores,
      alCambiar: (id: string, valor: string | null) => {
        setParametros(
          (anteriores) => {
            if (valor === null) anteriores.delete(id);
            else anteriores.set(id, valor);
            return anteriores;
          },
          { replace: true, preventScrollReset: true },
        );
      },
    },
  };
}
